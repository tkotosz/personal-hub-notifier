<?php

declare(strict_types=1);

namespace App\Application\UpdateNotificationSettings;

use App\Application\UpdateNotificationSettings\Component\CheckSettings;
use App\Application\UpdateNotificationSettings\Component\SaveSettings;
use App\Application\UpdateNotificationSettings\Data\SettingsToSave;
use App\Domain\InvalidSettings;
use App\Domain\QuietHours;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner sets the quiet hours (or turns them off). */
final readonly class UpdateNotificationSettings
{
    /** @return Pipeline<SettingsToSave, QuietHours, InvalidSettings|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SettingsToSave::class, 'Update notification settings')
            ->pipe(CheckSettings::class)
            ->pipe(SaveSettings::class);
    }
}
