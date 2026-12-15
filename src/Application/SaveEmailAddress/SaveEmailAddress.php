<?php

declare(strict_types=1);

namespace App\Application\SaveEmailAddress;

use App\Application\SaveEmailAddress\Component\CheckAddress;
use App\Application\SaveEmailAddress\Component\KeepAddress;
use App\Application\SaveEmailAddress\Data\AddressSaved;
use App\Application\SaveEmailAddress\Data\AddressToSave;
use App\Domain\InvalidSettings;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: the owner sets the address notifications are emailed to (from the owner's Gmail to
 * itself), or clears it (no email).
 */
final readonly class SaveEmailAddress
{
    /** @return Pipeline<AddressToSave, AddressSaved, InvalidSettings|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AddressToSave::class, 'Save email address')
            ->pipe(CheckAddress::class)
            ->pipe(KeepAddress::class);
    }
}
