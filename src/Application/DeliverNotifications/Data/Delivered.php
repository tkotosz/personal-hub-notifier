<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Data;

use Tkotosz\NoThrow\NoThrow;

/** What a round did: notifications sent, held by quiet hours, left for a retry, and ended unsent. */
final readonly class Delivered
{
    #[NoThrow]
    public function __construct(
        public int $sent = 0,
        public int $held = 0,
        public int $retrying = 0,
        public int $ended = 0,
    ) {
    }

    #[NoThrow]
    public function total(): int
    {
        return $this->sent + $this->held + $this->retrying + $this->ended;
    }
}
