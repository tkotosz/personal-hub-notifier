<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The registered devices. Every method throws a `RuntimeException` when the store is down. */
interface PushDevices
{
    /**
     * Registers it, or updates the name and keys of the device with the same endpoint.
     *
     * @throws RuntimeException
     */
    public function register(NewPushDevice $device, DateTimeImmutable $at): PushDevice;

    /** @throws RuntimeException */
    public function find(string $id): ?PushDevice;

    /**
     * @return list<PushDevice>
     * @throws RuntimeException
     */
    public function all(): array;

    /**
     * Whether there was one to remove.
     *
     * @throws RuntimeException
     */
    public function remove(string $id): bool;

    /** @throws RuntimeException */
    public function markSent(string $id, DateTimeImmutable $at): void;

    /** @throws RuntimeException */
    public function markFailed(string $id, DateTimeImmutable $at): void;
}
