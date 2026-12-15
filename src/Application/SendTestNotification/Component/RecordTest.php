<?php

declare(strict_types=1);

namespace App\Application\SendTestNotification\Component;

use App\Application\SendTestNotification\Data\TestAsked;
use App\Domain\Channels;
use App\Domain\Notification;
use App\Domain\NotificationRequest;
use App\Domain\Notifications;
use App\Domain\PushDevices;
use App\Domain\UnknownDevice;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** The test notification queued, keyed by the time it was asked (each one is new). */
final readonly class RecordTest
{
    public function __construct(
        private Notifications $notifications,
        private PushDevices $devices,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(TestAsked $test): Notification|UnknownDevice
    {
        if ($test->deviceId !== null && $this->devices->find($test->deviceId) === null) {
            return new UnknownDevice($test->deviceId);
        }
        $now = $this->clock->now();
        $key = 'test:' . $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

        return $this->notifications->record(NotificationRequest::test(
            $key,
            $test->byEmail ? null : $test->deviceId,
            $test->byEmail ? Channels::Email : Channels::Push,
            $now,
        ));
    }
}
