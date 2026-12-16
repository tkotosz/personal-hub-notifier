<?php

declare(strict_types=1);

namespace App\Application\DeleteNotification;

use App\Application\DeleteNotification\Component\DeleteOne;
use App\Application\DeleteNotification\Data\Deleted;
use App\Application\DeleteNotification\Data\NotificationToDelete;
use App\Domain\NotificationStillWaiting;
use App\Domain\UnknownNotification;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner deletes one notification from the history, for good. */
final readonly class DeleteNotification
{
    /** @return Pipeline<NotificationToDelete, Deleted, UnknownNotification|NotificationStillWaiting|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NotificationToDelete::class, 'Delete notification')
            ->pipe(DeleteOne::class);
    }
}
