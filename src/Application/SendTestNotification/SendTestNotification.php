<?php

declare(strict_types=1);

namespace App\Application\SendTestNotification;

use App\Application\SendTestNotification\Component\RecordTest;
use App\Application\SendTestNotification\Data\TestAsked;
use App\Domain\Notification;
use App\Domain\UnknownDevice;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: the owner checks that notifications arrive. A test notification is queued like
 * any other (the worker sends it within seconds), to one device or to all.
 */
final readonly class SendTestNotification
{
    /** @return Pipeline<TestAsked, Notification, UnknownDevice|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TestAsked::class, 'Send test notification')
            ->pipe(RecordTest::class);
    }
}
