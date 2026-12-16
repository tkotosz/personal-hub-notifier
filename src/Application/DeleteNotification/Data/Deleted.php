<?php

declare(strict_types=1);

namespace App\Application\DeleteNotification\Data;

use Tkotosz\NoThrow\NoThrow;

/** The notification removed from the history, with its deliveries. */
final readonly class Deleted
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
