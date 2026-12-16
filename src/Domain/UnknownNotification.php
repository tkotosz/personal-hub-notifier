<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No notification has this id (never asked for, or removed). */
final readonly class UnknownNotification implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
