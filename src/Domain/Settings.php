<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The owner's notification settings (the default until changed): quiet hours, the address
 * notifications are emailed to, and the channels the owner chose for a sender (overriding what the
 * sender asks).
 */
interface Settings
{
    /** @throws RuntimeException when the store is down */
    public function emailAddress(): ?EmailAddress;

    /** @throws RuntimeException when the store is down */
    public function saveEmailAddress(?EmailAddress $address): void;

    /**
     * The owner's channels by sender (the event's `source`).
     *
     * @return array<string, Channels>
     * @throws RuntimeException when the store is down
     */
    public function channelOverrides(): array;

    /**
     * Sets the channels for a sender, or (null) goes back to what the sender asks.
     *
     * @throws RuntimeException when the store is down
     */
    public function saveChannelOverride(string $source, ?Channels $channels): void;

    /** @throws RuntimeException when the store is down */
    public function quietHours(): QuietHours;

    /** @throws RuntimeException when the store is down */
    public function saveQuietHours(QuietHours $quietHours): void;
}
