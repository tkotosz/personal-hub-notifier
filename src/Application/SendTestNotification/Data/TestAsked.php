<?php

declare(strict_types=1);

namespace App\Application\SendTestNotification\Data;

use Tkotosz\NoThrow\NoThrow;

/** A test notification asked for: by push to this device, or to every device (null); or by email. */
final readonly class TestAsked
{
    #[NoThrow]
    public function __construct(public ?string $deviceId = null, public bool $byEmail = false)
    {
    }
}
