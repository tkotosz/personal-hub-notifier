<?php

declare(strict_types=1);

namespace App\Domain;


/** The way one delivery went: Web Push to a device, or an email. */
enum Channel: string
{
    case Push = 'push';
    case Email = 'email';
}
