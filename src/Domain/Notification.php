<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * A notification as the notifier keeps it: what was asked, the channels it goes by (the override
 * already applied), where it is, how many times push and email were tried. A withdrawal of a
 * group is kept as one too (`kind`), going by push only.
 */
final readonly class Notification
{
    #[NoThrow]
    public function __construct(
        public string $id,
        public string $source,
        public string $dedupeKey,
        public string $title,
        public ?string $text,
        public ?string $link,
        public Urgency $urgency,
        public NotificationStatus $status,
        public DateTimeImmutable $requestedAt,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $sentAt = null,
        public ?string $reason = null,
        public int $attempts = 0,
        public ?string $deviceId = null,
        public Channels $channels = Channels::Push,
        public int $emailAttempts = 0,
        public ?string $group = null,
        public bool $sticky = false,
        public bool $silent = false,
        /** @var list<NotificationAction> */
        public array $actions = [],
        public NotificationKind $kind = NotificationKind::Notification,
    ) {
    }

    /** Low and normal notifications wait out the quiet hours; a withdrawal never does. */
    #[NoThrow]
    public function waitsOutQuietHours(): bool
    {
        return $this->kind === NotificationKind::Notification && $this->urgency !== Urgency::High;
    }
}
