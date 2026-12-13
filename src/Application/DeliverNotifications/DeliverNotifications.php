<?php

declare(strict_types=1);

namespace App\Application\DeliverNotifications;

use App\Application\DeliverNotifications\Component\Deliver;
use App\Application\DeliverNotifications\Data\Delivered;
use App\Application\DeliverNotifications\Data\DeliveryRound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case the worker runs each round: what is due is sent to the devices, held through quiet
 * hours, retried, or ended (expired, no device, failed).
 */
final readonly class DeliverNotifications
{
    /** @return Pipeline<DeliveryRound, Delivered, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeliveryRound::class, 'Deliver notifications')
            ->pipe(Deliver::class);
    }
}
