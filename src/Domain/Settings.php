<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The owner's notification settings (the default until changed). */
interface Settings
{
    /** @throws RuntimeException when the store is down */
    public function quietHours(): QuietHours;

    /** @throws RuntimeException when the store is down */
    public function saveQuietHours(QuietHours $quietHours): void;
}
