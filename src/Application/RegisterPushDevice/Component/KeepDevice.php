<?php

declare(strict_types=1);

namespace App\Application\RegisterPushDevice\Component;

use App\Domain\NewPushDevice;
use App\Domain\PushDevice;
use App\Domain\PushDevices;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** The device kept, registered now. */
final readonly class KeepDevice
{
    public function __construct(private PushDevices $devices, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(NewPushDevice $device): PushDevice
    {
        return $this->devices->register($device, $this->clock->now());
    }
}
