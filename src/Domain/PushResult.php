<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** What the push service answered: accepted, failed (with why), or the subscription gone. */
final readonly class PushResult
{
    #[NoThrow]
    private function __construct(public DeliveryStatus $status, public ?string $error)
    {
    }

    #[NoThrow]
    public static function sent(): self
    {
        return new self(DeliveryStatus::Sent, null);
    }

    #[NoThrow]
    public static function failed(string $error): self
    {
        return new self(DeliveryStatus::Failed, $error);
    }

    #[NoThrow]
    public static function gone(string $error): self
    {
        return new self(DeliveryStatus::Gone, $error);
    }
}
