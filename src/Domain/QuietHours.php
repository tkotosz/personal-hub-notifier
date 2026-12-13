<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Tkotosz\NoThrow\NoThrow;

use function Safe\preg_match;

/**
 * The owner's quiet hours: from `start` to `end` (HH:MM, in the time zone; a window may span
 * midnight), or off (both null, or the same time). Low and normal notifications wait them out.
 */
final readonly class QuietHours
{
    #[NoThrow]
    private function __construct(public ?string $start, public ?string $end, public string $timeZone)
    {
    }

    /** The platform's default: 22:00 to 07:00 in Budapest. */
    #[NoThrow]
    public static function default(): self
    {
        return new self('22:00', '07:00', 'Europe/Budapest');
    }

    /** The setting, or the fields that are wrong. */
    public static function from(?string $start, ?string $end, string $timeZone): self|InvalidSettings
    {
        $problems = [];
        if (($start === null) !== ($end === null)) {
            $problems['quietHoursEnd'] = 'Both ends, or neither (quiet hours off).';
        }
        foreach (['quietHoursStart' => $start, 'quietHoursEnd' => $end] as $field => $time) {
            if ($time !== null && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                $problems[$field] = 'A time as HH:MM (00:00 to 23:59).';
            }
        }
        if (!in_array($timeZone, DateTimeZone::listIdentifiers(), true)) {
            $problems['timeZone'] = 'An IANA time zone, for example Europe/Budapest.';
        }

        return $problems === [] ? new self($start, $end, $timeZone) : new InvalidSettings($problems);
    }

    /** Whether the time falls in the quiet hours (never when they are off). */
    public function contains(DateTimeImmutable $time): bool
    {
        if ($this->start === null || $this->end === null || $this->start === $this->end) {
            return false;
        }
        $zone = in_array($this->timeZone, DateTimeZone::listIdentifiers(), true) ? $this->timeZone : 'UTC';
        $local = $time->setTimezone(new DateTimeZone($zone))->format('H:i');

        return $this->start < $this->end
            ? $local >= $this->start && $local < $this->end
            : $local >= $this->start || $local < $this->end;
    }
}
