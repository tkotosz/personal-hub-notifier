<?php

declare(strict_types=1);

namespace App\Application\ClearNotificationHistory\Data;

use Tkotosz\NoThrow\NoThrow;

/** How many notifications the clearing removed. */
final readonly class Cleared
{
    #[NoThrow]
    public function __construct(public int $count)
    {
    }
}
