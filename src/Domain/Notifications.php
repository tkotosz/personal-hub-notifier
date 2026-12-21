<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * The notifications, kept with their deliveries. A change that ends a notification announces it
 * in the same transaction: `notifier.notification.sent`, or `notifier.notification.failed` for a
 * failure (`NotificationStatus::isFailure()`). A withdrawal is kept and delivered like a
 * notification but announces nothing.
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
     * Keeps a withdrawal: the notifications of its source and group still waiting (queued, held)
     * end as withdrawn, and the withdrawal is kept as a row of its own: queued to be pushed when
     * `$push`, else already sent with no delivery. A duplicate (the source and key were
     * withdrawn before) is kept as one and changes nothing else. Announces nothing.
     *
     * @throws RuntimeException when the store is down
     */
    public function withdraw(Withdrawal $withdrawal, bool $push): Notification;

    /**
     * Keeps an invalid withdrawal as rejected, with the reason. Announces nothing.
     *
     * @throws RuntimeException when the store is down
     */
    public function rejectWithdrawal(InvalidRequest $request): Notification;

    /**
     * Whether something of the group may still be shown on the devices: the newest of its
     * withdrawals and of its notifications a device accepted (a sent delivery with a device) is a
     * notification. One that never reached a device (queued, held, failed, expired) replaces
     * nothing there, so an older one that did is still shown.
     *
     * @throws RuntimeException when the store is down
     */
    public function shownOnDevices(string $source, string $group): bool;

    /**
     * Those waiting (queued, held) whose next try is due, oldest first.
     *
     * @return list<Notification>
     * @throws RuntimeException when the store is down
     */
    public function due(DateTimeImmutable $now, int $max): array;

    /** @throws RuntimeException when the store is down */
    public function hold(string $id): void;

    /**
     * Waits for the next try: push and email each with their failed tries so far.
     *
     * @throws RuntimeException when the store is down
     */
    public function retryLater(string $id, int $attempts, int $emailAttempts, DateTimeImmutable $next): void;

    /**
     * Ends it: sent (with the time), or one of the failures with the reason; announced.
     *
     * @throws RuntimeException when the store is down
     */
    public function finish(string $id, NotificationStatus $status, ?string $reason, DateTimeImmutable $at): void;

    /**
     * One try: a push to a device, or an email (no device).
     *
     * @throws RuntimeException when the store is down
     */
    public function recordDelivery(
        string $id,
        Channel $channel,
        ?string $deviceId,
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
     * Whether it was emailed already (never emailed twice).
     *
     * @throws RuntimeException when the store is down
     */
    public function emailed(string $id): bool;

    /**
     * Removes the history older than the time; how many it removed.
     *
     * @throws RuntimeException when the store is down
     */
    public function removeBefore(DateTimeImmutable $before): int;

    /**
     * Removes one with its deliveries when it has ended (never a waiting one). Gives it as it
     * was, removed or (waiting) kept; null when there is none with this id.
     *
     * @throws RuntimeException when the store is down
     */
    public function removeEnded(string $id): ?Notification;
}
