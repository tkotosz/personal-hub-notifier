<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A notification as the notifier keeps it: what was asked, where it is, how many times it was tried. */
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
    ) {
    }
}
