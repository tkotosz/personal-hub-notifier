<?php

declare(strict_types=1);

namespace App\Application\SetChannelOverride\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the sender (an event's source) and its channels (push, email, push-then-email, both; null: as it asks). */
final readonly class OverrideToSet
{
    #[NoThrow]
    public function __construct(public string $source, public ?string $channels)
    {
    }
}
