<?php

declare(strict_types=1);

namespace App\Application\UnregisterPushDevice\Data;

use Tkotosz\NoThrow\NoThrow;

final readonly class DeviceToRemove
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
