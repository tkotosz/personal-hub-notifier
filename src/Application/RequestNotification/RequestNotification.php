<?php

declare(strict_types=1);

namespace App\Application\RequestNotification;

use App\Application\RequestNotification\Component\RecordRequest;
use App\Application\RequestNotification\Data\NotificationRequested;
use App\Domain\Notification;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case behind a `<service>.notification.requested` event: the request checked and kept
 * (queued, or rejected with the reason, or a duplicate of one asked before). Sending is the
 * worker's (DeliverNotifications), so an event is never lost to a push service being down.
 */
final readonly class RequestNotification
{
    /** @return Pipeline<NotificationRequested, Notification, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NotificationRequested::class, 'Request notification')
            ->pipe(RecordRequest::class);
    }
}
