<?php

declare(strict_types=1);

namespace App\Application\WithdrawNotifications\Component;

use App\Application\WithdrawNotifications\Data\GroupWithdrawn;
use App\Domain\InvalidRequest;
use App\Domain\Notification;
use App\Domain\Notifications;
use App\Domain\Withdrawal;
use RuntimeException;

/**
 * The withdrawal kept. The withdraw message is pushed only when something of the group may still
 * be shown on the devices (`Notifications::shownOnDevices()`): when nothing of the group reached
 * a device, or a withdrawal came after what did, there is nothing there to close.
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

        return $this->notifications->withdraw(
            $withdrawal,
            $this->notifications->shownOnDevices($withdrawal->source, $withdrawal->group),
        );
    }
}
