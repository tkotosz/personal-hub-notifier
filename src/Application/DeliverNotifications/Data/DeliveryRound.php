<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Data;

use Tkotosz\NoThrow\NoThrow;

/** One round of delivery: at most this many notifications looked at. */
final readonly class DeliveryRound
{
    /** @param positive-int $max */
    #[NoThrow]
    public function __construct(public int $max = 20)
    {
    }
}
