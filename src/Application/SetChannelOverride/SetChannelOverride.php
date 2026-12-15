<?php

declare(strict_types=1);

namespace App\Application\SetChannelOverride;

use App\Application\SetChannelOverride\Component\CheckOverride;
use App\Application\SetChannelOverride\Component\KeepOverride;
use App\Application\SetChannelOverride\Data\OverrideSet;
use App\Application\SetChannelOverride\Data\OverrideToSet;
use App\Domain\InvalidSettings;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: the owner chooses the channels for one sender's notifications (overriding what it
 * asks), or goes back to what the sender asks. It applies to what the sender asks for from now on.
 */
final readonly class SetChannelOverride
{
    /** @return Pipeline<OverrideToSet, OverrideSet, InvalidSettings|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OverrideToSet::class, 'Set channel override')
            ->pipe(CheckOverride::class)
            ->pipe(KeepOverride::class);
    }
}
