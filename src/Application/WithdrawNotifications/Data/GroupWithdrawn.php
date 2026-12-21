<?php

declare(strict_types=1);

namespace App\Application\WithdrawNotifications\Data;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A service withdrew a group: the event's source and data, and when it arrived. */
final readonly class GroupWithdrawn
{
    #[NoThrow]
    public function __construct(public string $source, public mixed $data, public DateTimeImmutable $at)
    {
    }
}
