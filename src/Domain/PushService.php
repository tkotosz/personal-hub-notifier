<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Web Push: one message encrypted for one device and handed to its push service, signed with the
 * platform's VAPID key. Never throws: a failure is the result. Every message goes out with Web
 * Push's highest urgency, whatever the notification's own: a phone holds back lower ones while it
 * idles (Android's Doze), and an owner's notification is never one that may wait.
 */
interface PushService
{
    /** @param int<0, max> $ttl seconds the push service may keep it for an offline device */
    public function send(PushDevice $device, string $payload, int $ttl): PushResult;
}
