<?php

declare(strict_types=1);

namespace App\Application\ClearNotificationHistory;

use App\Application\ClearNotificationHistory\Component\ClearEnded;
use App\Application\ClearNotificationHistory\Data\Cleared;
use App\Application\ClearNotificationHistory\Data\HistoryToClear;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner clears the history, for good; the waiting notifications stay. */
final readonly class ClearNotificationHistory
{
    /** @return Pipeline<HistoryToClear, Cleared, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(HistoryToClear::class, 'Clear notification history')
            ->pipe(ClearEnded::class);
    }
}
