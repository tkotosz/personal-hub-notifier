<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a notification is: waiting (queued, held by quiet hours) or done, and how it ended. */
enum NotificationStatus: string
{
    case Queued = 'QUEUED';
    case Held = 'HELD';
    case Sent = 'SENT';
    case Failed = 'FAILED';
    case Expired = 'EXPIRED';
    case NoDevice = 'NO_DEVICE';
    case Rejected = 'REJECTED';
    case Duplicate = 'DUPLICATE';
    /** Still waiting when its sender withdrew its group: never sent. */
    case Withdrawn = 'WITHDRAWN';

    /** Still to go: queued, or held by quiet hours. Never deleted. */
    public function isWaiting(): bool
    {
        return in_array($this, [self::Queued, self::Held], true);
    }

    /** Ended without reaching a device: the sender may want to know (`notifier.notification.failed`). */
    public function isFailure(): bool
    {
        return in_array($this, [self::Failed, self::Expired, self::NoDevice, self::Rejected], true);
    }
}
