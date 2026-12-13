<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\InvalidSettings;
use App\Domain\QuietHours;
use App\Domain\Settings;
use PDO;
use RuntimeException;
use Throwable;

/** The owner's settings, one row in the service's PostgreSQL database; the default until the first change. */
final readonly class PostgresSettings implements Settings
{
    public function __construct(private PDO $pdo)
    {
    }

    public function quietHours(): QuietHours
    {
        try {
            $row = $this->pdo->query('SELECT quiet_hours_start, quiet_hours_end, time_zone FROM settings WHERE id = 1');
            $row = $row === false ? false : $row->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            throw new RuntimeException('The settings could not be read: ' . $exception->getMessage(), 0, $exception);
        }
        if (!is_array($row)) {
            return QuietHours::default();
        }
        $quietHours = QuietHours::from(
            is_string($row['quiet_hours_start'] ?? null) ? $row['quiet_hours_start'] : null,
            is_string($row['quiet_hours_end'] ?? null) ? $row['quiet_hours_end'] : null,
            is_string($row['time_zone'] ?? null) ? $row['time_zone'] : '',
        );

        return $quietHours instanceof InvalidSettings ? QuietHours::default() : $quietHours;
    }

    public function saveQuietHours(QuietHours $quietHours): void
    {
        try {
            $this->pdo->prepare(
                'INSERT INTO settings (id, quiet_hours_start, quiet_hours_end, time_zone) VALUES (1, ?, ?, ?)'
                . ' ON CONFLICT (id) DO UPDATE SET quiet_hours_start = EXCLUDED.quiet_hours_start,'
                . ' quiet_hours_end = EXCLUDED.quiet_hours_end, time_zone = EXCLUDED.time_zone',
            )->execute([$quietHours->start, $quietHours->end, $quietHours->timeZone]);
        } catch (Throwable $exception) {
            throw new RuntimeException('The settings could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
