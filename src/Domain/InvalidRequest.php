<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * A request for a notification that cannot be sent (a required field missing, a link outside the
 * admin app), or a withdrawal that cannot be made: recorded as rejected with the reason, with
 * what could be read of it.
 */
final readonly class InvalidRequest implements DomainError
{
    #[NoThrow]
    public function __construct(
        public string $source,
        public string $dedupeKey,
        public string $title,
        public string $reason,
        public DateTimeImmutable $requestedAt,
    ) {
    }
}
