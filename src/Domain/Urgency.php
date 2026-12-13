<?php

declare(strict_types=1);

namespace App\Domain;

/** How urgent a notification is: sent as Web Push's `Urgency` header; `High` also goes through quiet hours. */
enum Urgency: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
}
