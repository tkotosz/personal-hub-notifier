<?php

declare(strict_types=1);

namespace App\Application\DeleteNotification\Component;

use App\Application\DeleteNotification\Data\Deleted;
use App\Application\DeleteNotification\Data\NotificationToDelete;
use App\Domain\Notifications;
use App\Domain\NotificationStillWaiting;
use App\Domain\UnknownNotification;
use RuntimeException;

final readonly class DeleteOne
{
    public function __construct(private Notifications $notifications)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(NotificationToDelete $toDelete): Deleted|UnknownNotification|NotificationStillWaiting
    {
        $notification = $this->notifications->removeEnded($toDelete->id);

        return match (true) {
            $notification === null => new UnknownNotification($toDelete->id),
            $notification->status->isWaiting() => new NotificationStillWaiting($notification),
            default => new Deleted($notification->id),
        };
    }
}
