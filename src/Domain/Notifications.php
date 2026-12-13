<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * The notifications, kept with their deliveries. A change that ends a notification announces it
 * in the same transaction: `notifier.notification.sent`, or `notifier.notification.failed` for a
 * failure (`NotificationStatus::isFailure()`).
 */
interface Notifications
{
    /**
     * Keeps a request as queued, or as a duplicate when its source and key were asked before.
     *
     * @throws RuntimeException when the store is down
     */
    public function record(NotificationRequest $request): Notification;

    /** @throws RuntimeException when the store is down */
    public function reject(InvalidRequest $request): Notification;

    /**
     * Those waiting (queued, held) whose next try is due, oldest first.
     *
     * @return list<Notification>
     * @throws RuntimeException when the store is down
     */
    public function due(DateTimeImmutable $now, int $max): array;

    /** @throws RuntimeException when the store is down */
    public function hold(string $id): void;

    /** @throws RuntimeException when the store is down */
    public function retryLater(string $id, int $attempts, DateTimeImmutable $next): void;

    /**
     * Ends it: sent (with the time), or one of the failures with the reason; announced.
     *
     * @throws RuntimeException when the store is down
     */
    public function finish(string $id, NotificationStatus $status, ?string $reason, DateTimeImmutable $at): void;

    /** @throws RuntimeException when the store is down */
    public function recordDelivery(
        string $id,
        string $deviceId,
        DeliveryStatus $status,
        DateTimeImmutable $at,
        ?string $error,
    ): void;

    /**
     * The devices that accepted it already (not sent again on a retry).
     *
     * @return list<string>
     * @throws RuntimeException when the store is down
     */
    public function acceptedBy(string $id): array;

    /**
     * Removes the history older than the time; how many it removed.
     *
     * @throws RuntimeException when the store is down
     */
    public function removeBefore(DateTimeImmutable $before): int;
}
