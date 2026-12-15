<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Component;

use App\Application\DeliverNotifications\Data\Delivered;
use App\Application\DeliverNotifications\Data\DeliveryRound;
use App\Domain\AdminAddress;
use App\Domain\Channel;
use App\Domain\Channels;
use App\Domain\DeliveryStatus;
use App\Domain\EmailAddress;
use App\Domain\EmailService;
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
 * quiet hours; the others go by their channels (the override applied when they were asked for):
 *
 * - push: to every device that hasn't accepted it yet (or the one device a test names). Refused
 *   by all: tried again after 10 s, 1 min and 5 min, then push gives up. A device whose
 *   subscription is gone (404, 410) is removed.
 * - email: to the owner's address (a setting), once. Failed: tried again on the same schedule;
 *   unavailable (no Gmail connection granted to the notifier, or it fails): not tried again, and an
 *   email-only notification goes by push instead. No address set: email is left out.
 * - push-then-email: email once push gave up, or at once when there is no device.
 * - both: push and email in the same round.
 *
 * Delivered by any channel: sent (a channel still failing does not hold it). Nothing left to try:
 * failed, or "no device" when there was no device to push to and no email went out.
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
        private EmailService $email,
        private AdminAddress $admin,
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
        $channels = $notification->channels;
        $address = $this->settings->emailAddress();
        $push = new ChannelState($notification->attempts);
        $email = new ChannelState($notification->emailAttempts);

        // push first, every round it is open; email-only goes by push when email is closed (no
        // address, unavailable, or given up)
        $emailClosed = $address === null || self::exhausted($email->attempts);
        $pushWanted = $channels->pushes() || ($channels === Channels::Email && $emailClosed);
        if ($pushWanted) {
            $this->pushRound($notification, $push, $now);
        }
        $emailWanted = !$emailClosed && !$this->notifications->emailed($notification->id) && (
            $channels->emailsAtOnce() || ($channels === Channels::PushThenEmail && $push->gaveUp)
        );
        if ($emailWanted && $address !== null) {
            $this->emailRound($notification, $address, $email, $now);
            if (($email->unavailable || $email->gaveUp) && $channels === Channels::Email && !$pushWanted) {
                $pushWanted = true;
                $this->pushRound($notification, $push, $now);
            }
        }

        if ($push->delivered || $email->delivered) {
            $this->notifications->finish($notification->id, NotificationStatus::Sent, null, $now);

            return 'sent';
        }
        $pushPending = $pushWanted && !$push->gaveUp && !$push->delivered;
        $emailPending = $emailWanted && !$email->gaveUp && !$email->unavailable;
        if ($pushPending || $emailPending) {
            $delays = [];
            if ($pushPending) {
                $delays[] = self::BACKOFF[$push->attempts] ?? 0;
            }
            if ($emailPending) {
                $delays[] = self::BACKOFF[$email->attempts] ?? 0;
            }
            $next = $now->modify('+' . min($delays) . ' seconds');
            $this->notifications->retryLater($notification->id, $push->attempts, $email->attempts, $next);

            return 'retrying';
        }
        $reasons = array_values(array_filter([$push->reason, $email->reason], is_string(...)));
        $noDevice = $pushWanted && $push->noDevice && !$emailWanted;
        $this->notifications->finish(
            $notification->id,
            $noDevice ? NotificationStatus::NoDevice : NotificationStatus::Failed,
            $reasons === [] ? 'Nothing to send it by' : implode('; ', $reasons),
            $now,
        );

        return 'ended';
    }

    /**
     * One try by push: to every device that hasn't accepted it yet.
     *
     * @throws RuntimeException when a store is down
     */
    private function pushRound(Notification $notification, ChannelState $state, DateTimeImmutable $now): void
    {
        if ($state->tried) {
            return;
        }
        $state->tried = true;
        if (self::exhausted($state->attempts)) {
            // given up in an earlier round (email goes on retrying)
            $state->gaveUp = true;
            $state->reason = 'No device accepted it';

            return;
        }
        $devices = $this->targets($notification);
        if ($devices === []) {
            $state->gaveUp = true;
            $state->noDevice = true;
            $state->reason = 'No device to send it to';

            return;
        }
        $accepted = $this->notifications->acceptedBy($notification->id);
        $state->delivered = $accepted !== [];
        $lastError = null;
        $ttl = max(0, $notification->expiresAt->getTimestamp() - $now->getTimestamp());
        foreach ($devices as $device) {
            if (in_array($device->id, $accepted, true)) {
                continue;
            }
            $result = $this->push->send($device, self::payload($notification), $ttl, $notification->urgency);
            $this->notifications->recordDelivery(
                $notification->id,
                Channel::Push,
                $device->id,
                $result->status,
                $now,
                $result->error,
            );
            match ($result->status) {
                DeliveryStatus::Sent => $this->devices->markSent($device->id, $now),
                DeliveryStatus::Failed => $this->devices->markFailed($device->id, $now),
                DeliveryStatus::Gone => $this->devices->remove($device->id),
            };
            $state->delivered = $state->delivered || $result->status === DeliveryStatus::Sent;
            $lastError = $result->error ?? $lastError;
        }
        if ($state->delivered) {
            return;
        }
        if ($this->targets($notification) === []) {
            $state->gaveUp = true;
            $state->noDevice = true;
            $state->reason = 'Every device was gone';

            return;
        }
        ++$state->attempts;
        if (!isset(self::BACKOFF[$state->attempts])) {
            $state->gaveUp = true;
            $state->reason = 'No device accepted it: ' . ($lastError ?? 'unknown error');
        }
    }

    /**
     * One try by email, to the owner's address.
     *
     * @throws RuntimeException when a store is down
     */
    private function emailRound(
        Notification $notification,
        EmailAddress $address,
        ChannelState $state,
        DateTimeImmutable $now,
    ): void {
        $state->tried = true;
        $result = $this->email->send($address, self::subject($notification), $this->body($notification));
        $this->notifications->recordDelivery(
            $notification->id,
            Channel::Email,
            null,
            $result->status,
            $now,
            $result->unavailable ? "Email unavailable: $result->error" : $result->error,
        );
        if ($result->status === DeliveryStatus::Sent) {
            $state->delivered = true;

            return;
        }
        if ($result->unavailable) {
            // not tried again: the attempts are used up, so later rounds leave email out
            $state->unavailable = true;
            $state->attempts = count(self::BACKOFF) + 1;
            $state->reason = "Email unavailable: $result->error";

            return;
        }
        ++$state->attempts;
        if (!isset(self::BACKOFF[$state->attempts])) {
            $state->gaveUp = true;
            $state->reason = 'The email failed: ' . ($result->error ?? 'unknown error');
        }
    }

    /** Whether a channel failed as often as it is tried (the first try and three retries). */
    private static function exhausted(int $attempts): bool
    {
        return $attempts > count(self::BACKOFF);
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

    /** The email's subject: the title on one line. */
    public static function subject(Notification $notification): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $notification->title));
    }

    /** The email's body: the text, then the link as a full admin address, then where it came from. */
    private function body(Notification $notification): string
    {
        $parts = [];
        if ($notification->text !== null) {
            $parts[] = $notification->text;
        }
        if ($notification->link !== null) {
            $parts[] = $this->admin->of($notification->link);
        }
        $parts[] = "— personal hub, from $notification->source";

        return implode("\n\n", $parts) . "\n";
    }
}
