<?php

declare(strict_types=1);

namespace App\Application\RegisterPushDevice;

use App\Application\RegisterPushDevice\Component\CheckDevice;
use App\Application\RegisterPushDevice\Component\KeepDevice;
use App\Application\RegisterPushDevice\Data\DeviceToRegister;
use App\Domain\InvalidDevice;
use App\Domain\PushDevice;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an installed admin app's push subscription checked and kept (updated when its endpoint is known). */
final readonly class RegisterPushDevice
{
    /** @return Pipeline<DeviceToRegister, PushDevice, InvalidDevice|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeviceToRegister::class, 'Register push device')
            ->pipe(CheckDevice::class)
            ->pipe(KeepDevice::class);
    }
}
