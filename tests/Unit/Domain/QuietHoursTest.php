<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidSettings;
use App\Domain\QuietHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class QuietHoursTest extends TestCase
{
    /** @return iterable<string, array{string|null, string|null, string, bool}> */
    public static function times(): iterable
    {
        // Budapest is UTC+1 in December
        yield 'over midnight, inside before it' => ['22:00', '07:00', '2026-12-14T21:30:00Z', true];
        yield 'over midnight, inside after it' => ['22:00', '07:00', '2026-12-15T05:59:00Z', true];
        yield 'over midnight, the end is outside' => ['22:00', '07:00', '2026-12-15T06:00:00Z', false];
        yield 'over midnight, the start is inside' => ['22:00', '07:00', '2026-12-14T21:00:00Z', true];
        yield 'over midnight, outside' => ['22:00', '07:00', '2026-12-14T12:00:00Z', false];
        yield 'in a day, inside' => ['13:00', '14:00', '2026-12-14T12:30:00Z', true];
        yield 'in a day, outside' => ['13:00', '14:00', '2026-12-14T13:00:00Z', false];
        yield 'off' => [null, null, '2026-12-14T23:00:00Z', false];
        yield 'the same start and end is off' => ['22:00', '22:00', '2026-12-14T21:00:00Z', false];
    }

    #[DataProvider('times')]
    public function testWhetherATimeIsInTheQuietHours(?string $start, ?string $end, string $time, bool $quiet): void
    {
        $quietHours = QuietHours::from($start, $end, 'Europe/Budapest');

        self::assertInstanceOf(QuietHours::class, $quietHours);
        self::assertSame($quiet, $quietHours->contains(new DateTimeImmutable($time)));
    }

    public function testWrongSettingsSayWhichField(): void
    {
        $settings = QuietHours::from('24:00', null, 'Mars/Olympus');

        self::assertInstanceOf(InvalidSettings::class, $settings);
        self::assertEqualsCanonicalizing(
            ['quietHoursEnd', 'quietHoursStart', 'timeZone'],
            array_keys($settings->problems),
        );
    }
}
