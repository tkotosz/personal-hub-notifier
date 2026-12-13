<?php

declare(strict_types=1);

namespace App\Application\RequestNotification\Data;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A service asked to notify the owner: the event's source and data, and when it arrived. */
final readonly class NotificationRequested
{
    #[NoThrow]
    public function __construct(public string $source, public mixed $data, public DateTimeImmutable $at)
    {
    }
}
