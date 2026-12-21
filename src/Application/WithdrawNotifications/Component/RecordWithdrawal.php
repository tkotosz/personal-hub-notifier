<?php

declare(strict_types=1);

namespace App\Application\WithdrawNotifications\Component;

use App\Application\WithdrawNotifications\Data\GroupWithdrawn;
use App\Domain\InvalidRequest;
use App\Domain\Notification;
use App\Domain\NotificationKind;
use App\Domain\Notifications;
use App\Domain\Withdrawal;
use RuntimeException;

/**
 * The withdrawal kept. The withdraw message is pushed only when the group's newest row is a
 * notification that a device accepted: when nothing of the group went out, or a withdrawal came
 * after it already, there is nothing on the devices to close.
 */
final readonly class RecordWithdrawal
{
    public function __construct(private Notifications $notifications)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(GroupWithdrawn $event): Notification
    {
        $withdrawal = Withdrawal::fromEvent($event->source, $event->data, $event->at);

        if ($withdrawal instanceof InvalidRequest) {
            return $this->notifications->rejectWithdrawal($withdrawal);
        }
        $newest = $this->notifications->newestInGroup($withdrawal->source, $withdrawal->group);
        $shown = $newest !== null
            && $newest->kind === NotificationKind::Notification
            && $this->notifications->acceptedBy($newest->id) !== [];

        return $this->notifications->withdraw($withdrawal, $shown);
    }
}
