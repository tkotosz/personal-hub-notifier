<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Component;

use App\Application\DeliverNotifications\Data\Delivered;
use App\Application\DeliverNotifications\Data\DeliveryRound;
use App\Domain\DeliveryStatus;
use App\Domain\Notification;
use App\Domain\Notifications;
use App\Domain\NotificationStatus;
use App\Domain\PushDevice;
use App\Domain\PushDevices;
use App\Domain\PushService;
use App\Domain\Settings;
use App\Domain\Urgency;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use RuntimeException;

use function Safe\json_encode;

/**
 * Each notification that is due, in order: expired ones end; low and normal ones wait out the
 * quiet hours; the others go to every device that hasn't accepted them yet (or the one device a
 * test names). Accepted by one device: sent. Refused by all: tried again after 10 s, 1 min and
 * 5 min, then failed. A device whose subscription is gone (404, 410) is removed; with none left,
 * the notification ends as "no device".
 */
final readonly class Deliver
{
    /** seconds to wait before retry 1, 2 and 3 */
    public const array BACKOFF = [1 => 10, 2 => 60, 3 => 300];

    public function __construct(
        private Notifications $notifications,
        private PushDevices $devices,
        private Settings $settings,
        private PushService $push,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException when a store is down */
    public function __invoke(DeliveryRound $round): Delivered
    {
        $now = $this->clock->now();
        $quietHours = $this->settings->quietHours();
        $counts = ['sent' => 0, 'held' => 0, 'retrying' => 0, 'ended' => 0];
        foreach ($this->notifications->due($now, $round->max) as $notification) {
            if ($notification->expiresAt <= $now) {
                $this->notifications->finish(
                    $notification->id,
                    NotificationStatus::Expired,
                    'Expired before it could be sent',
                    $now,
                );
                ++$counts['ended'];
            } elseif ($notification->urgency !== Urgency::High && $quietHours->contains($now)) {
                if ($notification->status !== NotificationStatus::Held) {
                    $this->notifications->hold($notification->id);
                }
                ++$counts['held'];
            } else {
                ++$counts[$this->send($notification, $now)];
            }
        }

        return new Delivered($counts['sent'], $counts['held'], $counts['retrying'], $counts['ended']);
    }

    /**
     * @return 'sent'|'retrying'|'ended'
     * @throws RuntimeException when a store is down
     */
    private function send(Notification $notification, DateTimeImmutable $now): string
    {
        $devices = $this->targets($notification);
        if ($devices === []) {
            $this->notifications->finish(
                $notification->id,
                NotificationStatus::NoDevice,
                'No device to send it to',
                $now,
            );

            return 'ended';
        }
        $accepted = $this->notifications->acceptedBy($notification->id);
        $sent = $accepted !== [];
        $lastError = null;
        $ttl = max(0, $notification->expiresAt->getTimestamp() - $now->getTimestamp());
        foreach ($devices as $device) {
            if (in_array($device->id, $accepted, true)) {
                continue;
            }
            $result = $this->push->send($device, self::payload($notification), $ttl, $notification->urgency);
            $this->notifications->recordDelivery($notification->id, $device->id, $result->status, $now, $result->error);
            match ($result->status) {
                DeliveryStatus::Sent => $this->devices->markSent($device->id, $now),
                DeliveryStatus::Failed => $this->devices->markFailed($device->id, $now),
                DeliveryStatus::Gone => $this->devices->remove($device->id),
            };
            $sent = $sent || $result->status === DeliveryStatus::Sent;
            $lastError = $result->error ?? $lastError;
        }
        if ($sent) {
            $this->notifications->finish($notification->id, NotificationStatus::Sent, null, $now);

            return 'sent';
        }
        if ($this->targets($notification) === []) {
            $this->notifications->finish(
                $notification->id,
                NotificationStatus::NoDevice,
                'Every device was gone',
                $now,
            );

            return 'ended';
        }
        $attempts = $notification->attempts + 1;
        if (!isset(self::BACKOFF[$attempts])) {
            $this->notifications->finish(
                $notification->id,
                NotificationStatus::Failed,
                'No device accepted it: ' . ($lastError ?? 'unknown error'),
                $now,
            );

            return 'ended';
        }
        $next = $now->modify('+' . self::BACKOFF[$attempts] . ' seconds');
        $this->notifications->retryLater($notification->id, $attempts, $next);

        return 'retrying';
    }

    /**
     * Every device, or the one the notification is for.
     *
     * @return list<PushDevice>
     * @throws RuntimeException when the store is down
     */
    private function targets(Notification $notification): array
    {
        if ($notification->deviceId === null) {
            return $this->devices->all();
        }
        $device = $this->devices->find($notification->deviceId);

        return $device === null ? [] : [$device];
    }

    /** The message the service worker shows (personal-hub contract/notifications.md, "The message"). */
    private static function payload(Notification $notification): string
    {
        return json_encode([
            'id' => $notification->id,
            'title' => $notification->title,
            'text' => $notification->text,
            'link' => $notification->link,
            'urgency' => $notification->urgency->value,
            'requestedAt' => $notification->requestedAt
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
