<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Notification settings that can't be kept: each wrong field with what it should be. */
final readonly class InvalidSettings implements DomainError
{
    /** @param non-empty-array<'quietHoursStart'|'quietHoursEnd'|'timeZone'|'emailAddress'|'source'|'channels', string> $problems */
    #[NoThrow]
    public function __construct(public array $problems)
    {
    }
}
