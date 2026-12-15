<?php

declare(strict_types=1);

namespace App\Application\SetChannelOverride\Component;

use App\Application\SetChannelOverride\Data\OverrideSet;
use App\Domain\Settings;
use RuntimeException;

/** The override kept. The store can be down: that throws. */
final readonly class KeepOverride
{
    public function __construct(private Settings $settings)
    {
    }

    /** @throws RuntimeException when the store is down */
    public function __invoke(OverrideSet $override): OverrideSet
    {
        $this->settings->saveChannelOverride($override->source, $override->channels);

        return $override;
    }
}
