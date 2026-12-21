<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the notifier listens to: its queue on the `events` exchange (named after the service;
 * the platform lets its broker user use only `notifier` and `notifier.*`) and the routing key
 * patterns bound to it: every service's `<service>.notification.requested` and
 * `<service>.notification.withdrawn`. `db:migrate` declares
 * them; the worker consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'notifier';

    /** @var list<string> */
    public const array PATTERNS = ['*.notification.requested', '*.notification.withdrawn'];
}
