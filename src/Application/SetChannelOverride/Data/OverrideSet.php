<?php

declare(strict_types=1);

namespace App\Application\SetChannelOverride\Data;

use App\Domain\Channels;
use Tkotosz\NoThrow\NoThrow;

/** The override kept: the sender and its channels (null: as it asks). */
final readonly class OverrideSet
{
    #[NoThrow]
    public function __construct(public string $source, public ?Channels $channels)
    {
    }
}
