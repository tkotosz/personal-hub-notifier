<?php

declare(strict_types=1);

namespace App\Application\DeleteNotification\Data;

use Tkotosz\NoThrow\NoThrow;

final readonly class NotificationToDelete
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
