<?php

declare(strict_types=1);

namespace App\Application\UpdateNotificationSettings\Component;

use App\Domain\QuietHours;
use App\Domain\Settings;
use RuntimeException;

final readonly class SaveSettings
{
    public function __construct(private Settings $settings)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(QuietHours $quietHours): QuietHours
    {
        $this->settings->saveQuietHours($quietHours);

        return $quietHours;
    }
}
