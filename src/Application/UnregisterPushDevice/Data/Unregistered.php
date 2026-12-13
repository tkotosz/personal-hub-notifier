<?php

declare(strict_types=1);

namespace App\Application\UnregisterPushDevice\Data;

use App\Domain\PushDevice;
use Tkotosz\NoThrow\NoThrow;

/** The device removed: it gets no more notifications; its past deliveries stay in the history without it. */
final readonly class Unregistered
{
    #[NoThrow]
    public function __construct(public PushDevice $device)
    {
    }
}
