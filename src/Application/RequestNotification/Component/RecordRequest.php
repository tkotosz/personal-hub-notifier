<?php

declare(strict_types=1);

namespace App\Application\RequestNotification\Component;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Domain\InvalidRequest;
use App\Domain\Notification;
use App\Domain\NotificationRequest;
use App\Domain\Notifications;
use RuntimeException;

/** The request kept: queued when it can be sent, rejected (and announced as failed) when it can't. */
final readonly class RecordRequest
{
    public function __construct(private Notifications $notifications)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(NotificationRequested $event): Notification
    {
        $request = NotificationRequest::fromEvent($event->source, $event->data, $event->at);

        return $request instanceof InvalidRequest
            ? $this->notifications->reject($request)
            : $this->notifications->record($request);
    }
}
