<?php

declare(strict_types=1);

namespace App\Application\RequestNotification\Component;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Domain\InvalidRequest;
use App\Domain\Notification;
use App\Domain\NotificationRequest;
use App\Domain\Notifications;
use App\Domain\Settings;
use RuntimeException;

/**
 * The request kept: queued when it can be sent (by the channels the owner chose for its sender, if
 * any, else those it asks for), rejected (and announced as failed) when it can't.
 */
final readonly class RecordRequest
{
    public function __construct(private Notifications $notifications, private Settings $settings)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(NotificationRequested $event): Notification
    {
        $request = NotificationRequest::fromEvent($event->source, $event->data, $event->at);

        if ($request instanceof InvalidRequest) {
            return $this->notifications->reject($request);
        }
        $override = $this->settings->channelOverrides()[$request->source] ?? null;

        return $this->notifications->record($override === null ? $request : $request->by($override));
    }
}
