<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Channels;
use App\Domain\EmailAddress;
use App\Domain\InvalidSettings;
use App\Domain\QuietHours;
use App\Domain\Settings;
use PDO;
use RuntimeException;
use Throwable;

/**
 * The owner's settings in the service's PostgreSQL database: one row (quiet hours, the email
 * address; the default until the first change), and the channels per sender.
 */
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

    public function emailAddress(): ?EmailAddress
    {
        try {
            $row = $this->pdo->query('SELECT email_address FROM settings WHERE id = 1');
            $address = $row === false ? false : $row->fetchColumn();
        } catch (Throwable $exception) {
            throw new RuntimeException('The settings could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return is_string($address) ? EmailAddress::from($address) : null;
    }

    public function saveEmailAddress(?EmailAddress $address): void
    {
        $default = QuietHours::default();
        try {
            // the row is made with the default quiet hours when nothing was saved before
            $this->pdo->prepare(
                'INSERT INTO settings (id, quiet_hours_start, quiet_hours_end, time_zone, email_address)'
                . ' VALUES (1, ?, ?, ?, ?) ON CONFLICT (id) DO UPDATE SET email_address = EXCLUDED.email_address',
            )->execute([$default->start, $default->end, $default->timeZone, $address?->asString()]);
        } catch (Throwable $exception) {
            throw new RuntimeException('The settings could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function channelOverrides(): array
    {
        try {
            $rows = $this->pdo->query('SELECT source, channels FROM channel_overrides ORDER BY source');
            $rows = $rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            throw new RuntimeException('The settings could not be read: ' . $exception->getMessage(), 0, $exception);
        }
        $overrides = [];
        foreach ($rows as $row) {
            $source = is_array($row) && is_string($row['source'] ?? null) ? $row['source'] : null;
            $channels = is_array($row) && is_string($row['channels'] ?? null)
                ? Channels::tryFrom($row['channels'])
                : null;
            if ($source !== null && $channels !== null) {
                $overrides[$source] = $channels;
            }
        }

        return $overrides;
    }

    public function saveChannelOverride(string $source, ?Channels $channels): void
    {
        try {
            if ($channels === null) {
                $this->pdo->prepare('DELETE FROM channel_overrides WHERE source = ?')->execute([$source]);
            } else {
                $this->pdo->prepare(
                    'INSERT INTO channel_overrides (source, channels) VALUES (?, ?)'
                    . ' ON CONFLICT (source) DO UPDATE SET channels = EXCLUDED.channels',
                )->execute([$source, $channels->value]);
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('The settings could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
