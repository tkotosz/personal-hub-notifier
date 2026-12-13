<?php

declare(strict_types=1);

namespace App\Domain;

/** What a device's push service said to one message: accepted, refused for now, or gone for good (404, 410). */
enum DeliveryStatus: string
{
    case Sent = 'SENT';
    case Failed = 'FAILED';
    case Gone = 'GONE';
}
