<?php

declare(strict_types=1);

namespace App\Application\RemoveOldHistory\Component;

use App\Application\RemoveOldHistory\Data\HistoryCleanup;
use App\Application\RemoveOldHistory\Data\Removed;
use App\Domain\Notifications;
use Psr\Clock\ClockInterface;
use RuntimeException;

final readonly class RemoveOld
{
    public function __construct(private Notifications $notifications, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(HistoryCleanup $cleanup): Removed
    {
        return new Removed($this->notifications->removeBefore(
            $this->clock->now()->modify('-' . HistoryCleanup::KEPT_DAYS . ' days'),
        ));
    }
}
