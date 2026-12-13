<?php

declare(strict_types=1);

namespace App\Tests\Support;

use DateTimeImmutable as PhpDateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable;

/** The time in the tests: set, and moved on by hand. */
final class FixedClock implements ClockInterface
{
    private PhpDateTimeImmutable $now;

    public function __construct(string $now = '2026-12-14T09:00:00Z')
    {
        $this->now = new DateTimeImmutable($now, new DateTimeZone('UTC'));
    }

    public function now(): PhpDateTimeImmutable
    {
        return $this->now;
    }

    public function set(string $time): void
    {
        $this->now = new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function forward(int $seconds): void
    {
        $this->now = $this->now->modify("+$seconds seconds");
    }
}
