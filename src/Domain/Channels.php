<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * How a notification reaches the owner (personal-hub contract/notifications.md, "Channels"): by
 * push, by email, by push and then email when no device took it, or by both at once. The sender
 * asks (`channels`, default push-then-email); the owner's override for the sender wins.
 */
enum Channels: string
{
    case Push = 'push';
    case Email = 'email';
    case PushThenEmail = 'push-then-email';
    case Both = 'both';

    /** Whether it goes by push (first, for push-then-email). */
    #[NoThrow]
    public function pushes(): bool
    {
        return $this !== self::Email;
    }

    /** Whether it goes by email from the start (not only when push gives up). */
    #[NoThrow]
    public function emailsAtOnce(): bool
    {
        return $this === self::Email || $this === self::Both;
    }
}
