<?php

declare(strict_types=1);

namespace App\Application\ClearNotificationHistory\Component;

use App\Application\ClearNotificationHistory\Data\Cleared;
use App\Application\ClearNotificationHistory\Data\HistoryToClear;
use App\Domain\Notifications;
use Psr\Clock\ClockInterface;
use RuntimeException;

final readonly class ClearEnded
{
    public function __construct(private Notifications $notifications, private ClockInterface $clock)
    {
    }

    /**
     * Everything that ended up to now, including what was asked for this very second: the same
     * removal as the 90-day cleanup, which never touches a waiting notification.
     *
     * @throws RuntimeException when the store is down
     */
    public function __invoke(HistoryToClear $clear): Cleared
    {
        return new Cleared($this->notifications->removeBefore($this->clock->now()->modify('+1 second')));
    }
}
