<?php

declare(strict_types=1);

namespace App\Application\SaveEmailAddress\Data;

use App\Domain\EmailAddress;
use Tkotosz\NoThrow\NoThrow;

/** The address kept (null: cleared). */
final readonly class AddressSaved
{
    #[NoThrow]
    public function __construct(public ?EmailAddress $address)
    {
    }
}
