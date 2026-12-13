<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No device has this id (never registered, or removed). */
final readonly class UnknownDevice implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
