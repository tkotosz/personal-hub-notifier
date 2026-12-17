<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * How urgent a notification is: shown in the admin app and in the message; `High` also goes through
 * quiet hours. Not Web Push's `Urgency` header: every push is sent as high (see PushService).
 */
enum Urgency: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
}
