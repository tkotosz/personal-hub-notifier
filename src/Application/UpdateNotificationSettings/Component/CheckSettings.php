<?php

declare(strict_types=1);

namespace App\Application\UpdateNotificationSettings\Component;

use App\Application\UpdateNotificationSettings\Data\SettingsToSave;
use App\Domain\InvalidSettings;
use App\Domain\QuietHours;

final readonly class CheckSettings
{
    public function __invoke(SettingsToSave $settings): QuietHours|InvalidSettings
    {
        return QuietHours::from($settings->quietHoursStart, $settings->quietHoursEnd, $settings->timeZone);
    }
}
