<?php

declare(strict_types=1);

namespace App\Application\RemoveOldHistory;

use App\Application\RemoveOldHistory\Component\RemoveOld;
use App\Application\RemoveOldHistory\Data\HistoryCleanup;
use App\Application\RemoveOldHistory\Data\Removed;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case the worker runs once an hour: the history older than 90 days removed (a log, not content). */
final readonly class RemoveOldHistory
{
    /** @return Pipeline<HistoryCleanup, Removed, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(HistoryCleanup::class, 'Remove old history')
            ->pipe(RemoveOld::class);
    }
}
