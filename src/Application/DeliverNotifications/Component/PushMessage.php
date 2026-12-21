<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Component;

use App\Domain\Notification;
use App\Domain\NotificationAction;
use App\Domain\NotificationKind;
use DateTimeZone;

use function Safe\json_encode;

/**
 * The message the service worker shows (personal-hub contract/notifications.md, "The message").
 * What was not asked for is left out: `group` (prefixed with the source, so two senders' groups
 * never meet), `sticky` and `silent` when false, `actions` when empty. A withdrawal is the withdraw
 * message ("Withdrawing"): its kind, id, group and the calm notification's title and text.
 */
final readonly class PushMessage
{
    public static function of(Notification $notification): string
    {
        if ($notification->kind === NotificationKind::Withdrawal) {
            return self::withdrawal($notification);
        }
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

    private static function withdrawal(Notification $withdrawal): string
    {
        $message = [
            'kind' => 'withdraw',
            'id' => $withdrawal->id,
            'group' => "$withdrawal->source:$withdrawal->group",
            'title' => $withdrawal->title,
        ];
        if ($withdrawal->text !== null) {
            $message['text'] = $withdrawal->text;
        }

        return json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
