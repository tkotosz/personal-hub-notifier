<?php

declare(strict_types=1);

namespace App\Application\UnregisterPushDevice\Component;

use App\Application\UnregisterPushDevice\Data\DeviceToRemove;
use App\Application\UnregisterPushDevice\Data\Unregistered;
use App\Domain\PushDevices;
use App\Domain\UnknownDevice;
use RuntimeException;

final readonly class RemoveDevice
{
    public function __construct(private PushDevices $devices)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(DeviceToRemove $device): Unregistered|UnknownDevice
    {
        $kept = $this->devices->find($device->id);

        return $kept !== null && $this->devices->remove($kept->id)
            ? new Unregistered($kept)
            : new UnknownDevice($device->id);
    }
}
