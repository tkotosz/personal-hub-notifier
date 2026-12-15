<?php

declare(strict_types=1);

namespace App\Application\ReadModel;

use App\Domain\Notification;
use App\Domain\NotificationStatus;
use App\Domain\PushDevice;
use RuntimeException;

/**
 * What the admin API reads: the history (newest first) with each notification's deliveries, and
 * the devices (newest first). Every method throws a `RuntimeException` when the store is down.
 */
interface NotificationHistory
{
    /**
     * @param positive-int $first
     * @return Page<Notification>
     * @throws RuntimeException
     */
    public function notifications(int $first, ?string $afterId, ?NotificationStatus $status): Page;

    /** @throws RuntimeException */
    public function notification(string $id): ?Notification;

    /**
     * Each notification's deliveries, oldest first.
     *
     * @param list<string> $ids
     * @return array<string, list<DeliveryRecord>>
     * @throws RuntimeException
     */
    public function deliveries(array $ids): array;

    /**
     * @param positive-int $first
     * @return Page<PushDevice>
     * @throws RuntimeException
     */
    public function devices(int $first, ?string $afterId): Page;

    /**
     * The senders that asked for notifications (the history's sources), by name.
     *
     * @return list<string>
     * @throws RuntimeException
     */
    public function sources(): array;
}
