<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The notification has not gone yet (queued, or held by quiet hours): it is not deleted. */
final readonly class NotificationStillWaiting implements DomainError
{
    #[NoThrow]
    public function __construct(public Notification $notification)
    {
    }
}
