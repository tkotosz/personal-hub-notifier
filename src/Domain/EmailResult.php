<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * What sending an email gave: sent, failed for now (Gmail or connections down: tried again), or
 * unavailable (no Gmail connection granted to the notifier, or it fails: not tried again, the
 * notification falls back to push).
 */
final readonly class EmailResult
{
    #[NoThrow]
    private function __construct(public DeliveryStatus $status, public ?string $error, public bool $unavailable)
    {
    }

    #[NoThrow]
    public static function sent(): self
    {
        return new self(DeliveryStatus::Sent, null, false);
    }

    #[NoThrow]
    public static function failed(string $error): self
    {
        return new self(DeliveryStatus::Failed, $error, false);
    }

    #[NoThrow]
    public static function unavailable(string $reason): self
    {
        return new self(DeliveryStatus::Failed, $reason, true);
    }
}
