<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ReadModel\DeliveryRecord;
use App\Application\ReadModel\NotificationHistory;
use App\Application\ReadModel\Page;
use App\Domain\Channel;
use App\Domain\Channels;
use App\Domain\DeliveryStatus;
use App\Domain\EmailAddress;
use App\Domain\InvalidRequest;
use App\Domain\NewPushDevice;
use App\Domain\Notification;
use App\Domain\NotificationKind;
use App\Domain\NotificationRequest;
use App\Domain\Notifications;
use App\Domain\NotificationStatus;
use App\Domain\PushDevice;
use App\Domain\PushDevices;
use App\Domain\QuietHours;
use App\Domain\Settings;
use App\Domain\Urgency;
use App\Domain\Withdrawal;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use RuntimeException;

/**
 * The notifier's data in memory, for the application tests: the notifications with their
 * deliveries, the devices, the settings, and the events a change would announce (`announced`:
 * "type id").
 */
final class InMemoryNotifier implements Notifications, NotificationHistory, PushDevices, Settings
{
    /** @var array<string, Notification> by id, in the order kept */
    private array $notifications = [];

    /** @var array<string, DateTimeImmutable|null> next try of each waiting notification */
    private array $nextAttempt = [];

    /** @var array<string, list<DeliveryRecord>> */
    private array $deliveries = [];

    /** @var array<string, PushDevice> by id, in the order registered */
    private array $devices = [];

    private ?QuietHours $quietHours = null;
    private ?EmailAddress $emailAddress = null;
    /** @var array<string, Channels> */
    private array $overrides = [];

    /** @var list<string> the events a change announced: "type id" */
    public array $announced = [];

    public function record(NotificationRequest $request): Notification
    {
        $taken = array_filter($this->notifications, static fn (Notification $kept): bool
            => $kept->kind === NotificationKind::Notification
            && $kept->source === $request->source && $kept->dedupeKey === $request->dedupeKey
            && !in_array($kept->status, [NotificationStatus::Duplicate, NotificationStatus::Rejected], true));
        $notification = new Notification(
            Uuid7::at($request->requestedAt),
            $request->source,
            $request->dedupeKey,
            $request->title,
            $request->text,
            $request->link,
            $request->urgency,
            $taken === [] ? NotificationStatus::Queued : NotificationStatus::Duplicate,
            $request->requestedAt,
            $request->expiresAt,
            reason: $taken === [] ? null : 'Asked for before (the same source and dedupeKey)',
            deviceId: $request->deviceId,
            channels: $request->channels,
            group: $request->group,
            sticky: $request->sticky,
            silent: $request->silent,
            actions: $request->actions,
        );
        $this->notifications[$notification->id] = $notification;
        $this->nextAttempt[$notification->id] = null;

        return $notification;
    }

    public function reject(InvalidRequest $request): Notification
    {
        $notification = new Notification(
            Uuid7::at($request->requestedAt),
            $request->source,
            $request->dedupeKey,
            $request->title === '' ? '(no title)' : $request->title,
            null,
            null,
            Urgency::Normal,
            NotificationStatus::Rejected,
            $request->requestedAt,
            $request->requestedAt,
            reason: $request->reason,
        );
        $this->notifications[$notification->id] = $notification;
        $this->announced[] = "notifier.notification.failed $notification->id";

        return $notification;
    }

    public function withdraw(Withdrawal $withdrawal, bool $push): Notification
    {
        $taken = array_filter($this->notifications, static fn (Notification $kept): bool
            => $kept->kind === NotificationKind::Withdrawal
            && $kept->source === $withdrawal->source && $kept->dedupeKey === $withdrawal->dedupeKey
            && !in_array($kept->status, [NotificationStatus::Duplicate, NotificationStatus::Rejected], true));
        $status = match (true) {
            $taken !== [] => NotificationStatus::Duplicate,
            $push => NotificationStatus::Queued,
            default => NotificationStatus::Sent,
        };
        $notification = new Notification(
            Uuid7::at($withdrawal->requestedAt),
            $withdrawal->source,
            $withdrawal->dedupeKey,
            $withdrawal->title,
            $withdrawal->text,
            null,
            Urgency::High,
            $status,
            $withdrawal->requestedAt,
            $withdrawal->expiresAt(),
            sentAt: $status === NotificationStatus::Sent ? $withdrawal->requestedAt : null,
            reason: $taken === [] ? null : 'Withdrawn before (the same source and dedupeKey)',
            group: $withdrawal->group,
            kind: NotificationKind::Withdrawal,
        );
        if ($taken === []) {
            foreach ($this->notifications as $id => $kept) {
                if (
                    $kept->kind === NotificationKind::Notification && $kept->status->isWaiting()
                    && $kept->source === $withdrawal->source && $kept->group === $withdrawal->group
                ) {
                    $this->change($id, [
                        'status' => NotificationStatus::Withdrawn,
                        'reason' => 'Its sender withdrew the group',
                    ]);
                    $this->nextAttempt[$id] = null;
                }
            }
        }
        $this->notifications[$notification->id] = $notification;
        $this->nextAttempt[$notification->id] = null;

        return $notification;
    }

    public function rejectWithdrawal(InvalidRequest $request): Notification
    {
        $notification = new Notification(
            Uuid7::at($request->requestedAt),
            $request->source,
            $request->dedupeKey,
            $request->title === '' ? '(no title)' : $request->title,
            null,
            null,
            Urgency::Normal,
            NotificationStatus::Rejected,
            $request->requestedAt,
            $request->requestedAt,
            reason: $request->reason,
            kind: NotificationKind::Withdrawal,
        );
        $this->notifications[$notification->id] = $notification;

        return $notification;
    }

    public function shownOnDevices(string $source, string $group): bool
    {
        $newest = null;
        foreach ($this->notifications as $kept) {
            if (
                $kept->source === $source && $kept->group === $group
                && !in_array($kept->status, [NotificationStatus::Duplicate, NotificationStatus::Rejected], true)
                && ($kept->kind === NotificationKind::Withdrawal || $this->acceptedBy($kept->id) !== [])
            ) {
                $newest = $kept;
            }
        }

        return $newest !== null && $newest->kind === NotificationKind::Notification;
    }

    public function due(DateTimeImmutable $now, int $max): array
    {
        $due = array_filter(
            $this->notifications,
            fn (Notification $notification): bool => in_array(
                $notification->status,
                [NotificationStatus::Queued, NotificationStatus::Held],
                true,
            ) && ($this->nextAttempt[$notification->id] ?? null) <= $now,
        );

        return array_slice(array_values($due), 0, $max);
    }

    public function hold(string $id): void
    {
        $this->change($id, ['status' => NotificationStatus::Held]);
    }

    public function retryLater(string $id, int $attempts, int $emailAttempts, DateTimeImmutable $next): void
    {
        $this->change($id, [
            'status' => NotificationStatus::Queued,
            'attempts' => $attempts,
            'emailAttempts' => $emailAttempts,
        ]);
        $this->nextAttempt[$id] = $next;
    }

    public function finish(string $id, NotificationStatus $status, ?string $reason, DateTimeImmutable $at): void
    {
        $this->change($id, [
            'status' => $status,
            'reason' => $reason,
            'sentAt' => $status === NotificationStatus::Sent ? $at : null,
        ]);
        if ($this->notifications[$id]->kind === NotificationKind::Withdrawal) {
            return;
        }
        if ($status === NotificationStatus::Sent) {
            $this->announced[] = "notifier.notification.sent $id";
        } elseif ($status->isFailure()) {
            $this->announced[] = "notifier.notification.failed $id";
        }
    }

    public function recordDelivery(
        string $id,
        Channel $channel,
        ?string $deviceId,
        DeliveryStatus $status,
        DateTimeImmutable $at,
        ?string $error,
    ): void {
        $this->deliveries[$id][] = new DeliveryRecord($deviceId, $status, $at, $error, $channel);
    }

    public function emailed(string $id): bool
    {
        foreach ($this->deliveries[$id] ?? [] as $delivery) {
            if ($delivery->channel === Channel::Email && $delivery->status === DeliveryStatus::Sent) {
                return true;
            }
        }

        return false;
    }

    public function sources(): array
    {
        $sources = array_values(array_unique(array_map(
            static fn (Notification $notification): string => $notification->source,
            $this->notifications,
        )));
        sort($sources);

        return $sources;
    }

    public function acceptedBy(string $id): array
    {
        $accepted = [];
        foreach ($this->deliveries[$id] ?? [] as $delivery) {
            if ($delivery->status === DeliveryStatus::Sent && $delivery->deviceId !== null) {
                $accepted[] = $delivery->deviceId;
            }
        }

        return array_values(array_unique($accepted));
    }

    public function removeBefore(DateTimeImmutable $before): int
    {
        $old = array_filter($this->notifications, static fn (Notification $notification): bool
            => $notification->requestedAt < $before
            && !in_array($notification->status, [NotificationStatus::Queued, NotificationStatus::Held], true));
        foreach (array_keys($old) as $id) {
            unset($this->notifications[$id], $this->deliveries[$id]);
        }

        return count($old);
    }

    public function removeEnded(string $id): ?Notification
    {
        $notification = $this->notifications[$id] ?? null;
        if ($notification !== null && !$notification->status->isWaiting()) {
            unset($this->notifications[$id], $this->deliveries[$id]);
        }

        return $notification;
    }

    public function notifications(int $first, ?string $afterId, ?NotificationStatus $status): Page
    {
        $all = array_values(array_filter(
            array_reverse($this->notifications),
            static fn (Notification $notification): bool => $status === null || $notification->status === $status,
        ));

        return self::page($all, $first, $afterId);
    }

    public function notification(string $id): ?Notification
    {
        return $this->notifications[$id] ?? null;
    }

    public function deliveries(array $ids): array
    {
        $deliveries = [];
        foreach ($ids as $id) {
            $deliveries[$id] = $this->deliveries[$id] ?? [];
        }

        return $deliveries;
    }

    public function devices(int $first, ?string $afterId): Page
    {
        return self::page(array_values(array_reverse($this->devices)), $first, $afterId);
    }

    public function register(NewPushDevice $device, DateTimeImmutable $at): PushDevice
    {
        foreach ($this->devices as $kept) {
            if ($kept->endpoint === $device->endpoint) {
                return $this->devices[$kept->id] = new PushDevice(
                    $kept->id,
                    $device->name,
                    $kept->endpoint,
                    $device->p256dh,
                    $device->auth,
                    $kept->registeredAt,
                    $kept->lastSentAt,
                    $kept->lastFailedAt,
                );
            }
        }
        $kept = new PushDevice(Uuid7::at($at), $device->name, $device->endpoint, $device->p256dh, $device->auth, $at);

        return $this->devices[$kept->id] = $kept;
    }

    public function find(string $id): ?PushDevice
    {
        return $this->devices[$id] ?? null;
    }

    public function all(): array
    {
        return array_values($this->devices);
    }

    public function remove(string $id): bool
    {
        if (!isset($this->devices[$id])) {
            return false;
        }
        unset($this->devices[$id]);
        foreach ($this->deliveries as $notification => $deliveries) {
            foreach ($deliveries as $index => $delivery) {
                $deliveries[$index] = $delivery->deviceId !== $id
                    ? $delivery
                    : new DeliveryRecord(null, $delivery->status, $delivery->at, $delivery->error);
            }
            $this->deliveries[$notification] = $deliveries;
        }

        return true;
    }

    public function markSent(string $id, DateTimeImmutable $at): void
    {
        $device = $this->devices[$id] ?? throw new RuntimeException("No device $id");
        $this->devices[$id] = new PushDevice(
            $device->id,
            $device->name,
            $device->endpoint,
            $device->p256dh,
            $device->auth,
            $device->registeredAt,
            $at,
            $device->lastFailedAt,
        );
    }

    public function markFailed(string $id, DateTimeImmutable $at): void
    {
        $device = $this->devices[$id] ?? throw new RuntimeException("No device $id");
        $this->devices[$id] = new PushDevice(
            $device->id,
            $device->name,
            $device->endpoint,
            $device->p256dh,
            $device->auth,
            $device->registeredAt,
            $device->lastSentAt,
            $at,
        );
    }

    public function quietHours(): QuietHours
    {
        return $this->quietHours ?? QuietHours::default();
    }

    public function saveQuietHours(QuietHours $quietHours): void
    {
        $this->quietHours = $quietHours;
    }

    public function emailAddress(): ?EmailAddress
    {
        return $this->emailAddress;
    }

    public function saveEmailAddress(?EmailAddress $address): void
    {
        $this->emailAddress = $address;
    }

    public function channelOverrides(): array
    {
        ksort($this->overrides);

        return $this->overrides;
    }

    public function saveChannelOverride(string $source, ?Channels $channels): void
    {
        if ($channels === null) {
            unset($this->overrides[$source]);
        } else {
            $this->overrides[$source] = $channels;
        }
    }

    /** @return list<Notification> every notification kept, oldest first (for the tests' checks) */
    public function kept(): array
    {
        return array_values($this->notifications);
    }

    /**
     * @param array{
     *     status?: NotificationStatus,
     *     reason?: string|null,
     *     sentAt?: DateTimeImmutable|null,
     *     attempts?: int,
     *     emailAttempts?: int,
     * } $changes
     */
    private function change(string $id, array $changes): void
    {
        $old = $this->notifications[$id] ?? throw new RuntimeException("No notification $id");
        $this->notifications[$id] = new Notification(
            $old->id,
            $old->source,
            $old->dedupeKey,
            $old->title,
            $old->text,
            $old->link,
            $old->urgency,
            $changes['status'] ?? $old->status,
            $old->requestedAt,
            $old->expiresAt,
            array_key_exists('sentAt', $changes) ? $changes['sentAt'] : $old->sentAt,
            array_key_exists('reason', $changes) ? $changes['reason'] : $old->reason,
            $changes['attempts'] ?? $old->attempts,
            $old->deviceId,
            $old->channels,
            $changes['emailAttempts'] ?? $old->emailAttempts,
            $old->group,
            $old->sticky,
            $old->silent,
            $old->actions,
            $old->kind,
        );
    }

    /**
     * @template T of Notification|PushDevice
     * @param list<T> $all newest first
     * @param positive-int $first
     * @return Page<T>
     */
    private static function page(array $all, int $first, ?string $afterId): Page
    {
        $start = 0;
        if ($afterId !== null) {
            foreach ($all as $index => $item) {
                if ($item->id === $afterId) {
                    $start = $index + 1;
                }
            }
        }

        return new Page(array_slice($all, $start, $first), count($all) > $start + $first, count($all));
    }
}
