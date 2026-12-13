<?php

declare(strict_types=1);

namespace App\Application\ReadModel;

use App\Domain\DeliveryStatus;
use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** One try to send a notification to one device (null once the device is removed). */
final readonly class DeliveryRecord
{
    #[NoThrow]
    public function __construct(
        public ?string $deviceId,
        public DeliveryStatus $status,
        public DateTimeImmutable $at,
        public ?string $error,
    ) {
    }
}
