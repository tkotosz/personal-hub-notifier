<?php

declare(strict_types=1);

namespace App\Application\RegisterPushDevice\Component;

use App\Application\RegisterPushDevice\Data\DeviceToRegister;
use App\Domain\InvalidDevice;
use App\Domain\NewPushDevice;

/** The subscription checked: a device to keep, or the fields that are wrong. */
final readonly class CheckDevice
{
    public function __invoke(DeviceToRegister $device): NewPushDevice|InvalidDevice
    {
        return NewPushDevice::from($device->endpoint, $device->p256dh, $device->auth, $device->name);
    }
}
