<?php

declare(strict_types=1);

namespace App\Application\UnregisterPushDevice;

use App\Application\UnregisterPushDevice\Component\RemoveDevice;
use App\Application\UnregisterPushDevice\Data\DeviceToRemove;
use App\Application\UnregisterPushDevice\Data\Unregistered;
use App\Domain\UnknownDevice;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a device no longer gets notifications (the owner turned them off, or removed it). */
final readonly class UnregisterPushDevice
{
    /** @return Pipeline<DeviceToRemove, Unregistered, UnknownDevice|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeviceToRemove::class, 'Unregister push device')
            ->pipe(RemoveDevice::class);
    }
}
