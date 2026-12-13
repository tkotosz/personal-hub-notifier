<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidDevice;
use App\Domain\NewPushDevice;
use App\Tests\Support\Subscriptions;
use PHPUnit\Framework\TestCase;

final class NewPushDeviceTest extends TestCase
{
    public function testASubscriptionIsADevice(): void
    {
        $device = NewPushDevice::from(
            'https://fcm.googleapis.com/fcm/send/abc',
            Subscriptions::p256dh(),
            Subscriptions::auth(),
            ' Phone ',
        );

        self::assertInstanceOf(NewPushDevice::class, $device);
        self::assertSame('Phone', $device->name);
    }

    public function testEveryWrongFieldIsNamed(): void
    {
        $device = NewPushDevice::from('http://push.example/abc', 'not a key', 'short', str_repeat('n', 61));

        self::assertInstanceOf(InvalidDevice::class, $device);
        self::assertSame(['endpoint', 'p256dh', 'auth', 'name'], array_keys($device->problems));
    }
}
