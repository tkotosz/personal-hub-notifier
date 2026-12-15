<?php

declare(strict_types=1);

namespace App\Application\SaveEmailAddress\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the address as typed; empty or null clears it. */
final readonly class AddressToSave
{
    #[NoThrow]
    public function __construct(public ?string $address)
    {
    }
}
