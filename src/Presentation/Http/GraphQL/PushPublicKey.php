<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

/** The platform's VAPID public key (base64url), which the admin app subscribes with (`VAPID_PUBLIC_KEY`). */
final readonly class PushPublicKey
{
    public function __construct(public string $key)
    {
    }
}
