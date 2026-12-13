<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * An installed admin app that allowed notifications: its push subscription (the push service's
 * endpoint, a capability URL never shown in the API, and the keys messages are encrypted for).
 */
final readonly class PushDevice
{
    #[NoThrow]
    public function __construct(
        public string $id,
        public string $name,
        public string $endpoint,
        public string $p256dh,
        public string $auth,
        public DateTimeImmutable $registeredAt,
        public ?DateTimeImmutable $lastSentAt = null,
        public ?DateTimeImmutable $lastFailedAt = null,
    ) {
    }
}
