<?php

declare(strict_types=1);

namespace App\Application\SaveEmailAddress\Component;

use App\Application\SaveEmailAddress\Data\AddressSaved;
use App\Domain\Settings;
use RuntimeException;

/** The address kept. The store can be down: that throws. */
final readonly class KeepAddress
{
    public function __construct(private Settings $settings)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(AddressSaved $saved): AddressSaved
    {
        $this->settings->saveEmailAddress($saved->address);

        return $saved;
    }
}
