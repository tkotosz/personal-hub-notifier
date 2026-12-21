<?php

declare(strict_types=1);

namespace App\Application\WithdrawNotifications;

use App\Application\WithdrawNotifications\Component\RecordWithdrawal;
use App\Application\WithdrawNotifications\Data\GroupWithdrawn;
use App\Domain\Notification;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case behind a `<service>.notification.withdrawn` event: the withdrawal checked and kept
 * (or rejected with the reason, or a duplicate of one made before); what of the group still waits
 * is never sent. Pushing the withdraw message is the worker's (DeliverNotifications).
 */
final readonly class WithdrawNotifications
{
    /** @return Pipeline<GroupWithdrawn, Notification, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GroupWithdrawn::class, 'Withdraw notifications')
            ->pipe(RecordWithdrawal::class);
    }
}
