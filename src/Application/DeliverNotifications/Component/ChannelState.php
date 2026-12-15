<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications\Component;


/** How one channel went for a notification in this round: tried, delivered, given up, why. */
final class ChannelState
{
    public bool $tried = false;
    public bool $delivered = false;
    public bool $gaveUp = false;
    /** no device to push to */
    public bool $noDevice = false;
    /** email could not be sent at all (no connection): not tried again */
    public bool $unavailable = false;
    public ?string $reason = null;

    /** @param int $attempts the failed tries before this round */
    public function __construct(public int $attempts)
    {
    }
}
