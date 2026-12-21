<?php

declare(strict_types=1);

namespace App\Domain;

/** What a row of the history is: a notification a service asked for, or the withdrawal of a group. */
enum NotificationKind: string
{
    case Notification = 'NOTIFICATION';
    case Withdrawal = 'WITHDRAWAL';
}
