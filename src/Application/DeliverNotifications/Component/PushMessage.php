<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Component;

use App\Domain\Notification;
use App\Domain\NotificationAction;
use DateTimeZone;

use function Safe\json_encode;

/**
 * The message the service worker shows (personal-hub contract/notifications.md, "The message").
 * What was not asked for is left out: `group` (prefixed with the source, so two senders' groups
 * never meet), `sticky` and `silent` when false, `actions` when empty.
 */
final readonly class PushMessage
{
    public static function of(Notification $notification): string
    {
        $message = [
            'id' => $notification->id,
            'title' => $notification->title,
            'text' => $notification->text,
            'link' => $notification->link,
            'urgency' => $notification->urgency->value,
            'requestedAt' => $notification->requestedAt
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z'),
        ];
        if ($notification->group !== null) {
            $message['group'] = "$notification->source:$notification->group";
        }
        if ($notification->sticky) {
            $message['sticky'] = true;
        }
        if ($notification->silent) {
            $message['silent'] = true;
        }
        if ($notification->actions !== []) {
            $message['actions'] = array_map(
                static fn (NotificationAction $action): array
                    => ['title' => $action->title, 'link' => $action->link],
                $notification->actions,
            );
        }

        return json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
