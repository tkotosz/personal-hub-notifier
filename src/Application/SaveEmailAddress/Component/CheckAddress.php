<?php

declare(strict_types=1);

namespace App\Application\SaveEmailAddress\Component;

use App\Application\SaveEmailAddress\Data\AddressSaved;
use App\Application\SaveEmailAddress\Data\AddressToSave;
use App\Domain\EmailAddress;
use App\Domain\InvalidSettings;
use Tkotosz\NoThrow\NoThrow;

/** The address checked: one bare address, or nothing. */
final readonly class CheckAddress
{
    #[NoThrow]
    public function __invoke(AddressToSave $command): AddressSaved|InvalidSettings
    {
        $text = trim($command->address ?? '');
        if ($text === '') {
            return new AddressSaved(null);
        }
        $address = EmailAddress::from($text);

        return $address === null
            ? new InvalidSettings(['emailAddress' => 'One email address, such as owner@example.org.'])
            : new AddressSaved($address);
    }
}
