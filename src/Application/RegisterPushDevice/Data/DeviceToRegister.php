<?php

declare(strict_types=1);

namespace App\Application\RegisterPushDevice\Data;

use Tkotosz\NoThrow\NoThrow;

/** The subscription the admin app got from `pushManager.subscribe()`, and the name the owner gave the device. */
final readonly class DeviceToRegister
{
    #[NoThrow]
    public function __construct(
        public string $endpoint,
        public string $p256dh,
        public string $auth,
        public string $name,
    ) {
    }
}
