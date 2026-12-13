<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use DateTimeImmutable;
use DateTimeZone;

/** Times to and from PostgreSQL: written in UTC with microseconds, read back through to_char(). */
final readonly class Times
{
    /** how a time is written to the database */
    private const string WRITE = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern for a column, and PHP's for it */
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public static function write(DateTimeImmutable $time): string
    {
        return $time->format(self::WRITE);
    }

    public static function writeOrNull(?DateTimeImmutable $time): ?string
    {
        return $time === null ? null : self::write($time);
    }

    /** The SQL reading a column as text in the form `read()` takes, named after the column. */
    public static function select(string $column): string
    {
        return "to_char($column AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS $column";
    }

    public static function read(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
