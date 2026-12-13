<?php

declare(strict_types=1);

namespace App\Application\UpdateNotificationSettings\Data;

use Tkotosz\NoThrow\NoThrow;

final readonly class SettingsToSave
{
    #[NoThrow]
    public function __construct(public ?string $quietHoursStart, public ?string $quietHoursEnd, public string $timeZone)
    {
    }
}
