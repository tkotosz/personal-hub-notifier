<?php

declare(strict_types=1);

namespace App\Infrastructure\WebPush;

use App\Domain\PushDevice;
use App\Domain\PushResult;
use App\Domain\PushService;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Throwable;

/**
 * Web Push through minishlink/web-push: the message encrypted for the device (aes128gcm, RFC
 * 8291), signed with the platform's VAPID key (RFC 8292), sent to the device's push service with
 * a 10-second timeout and the `Urgency: high` header (see PushService). The answer never carries
 * the endpoint (a capability URL): an error is the push service's status and reason, or what went
 * wrong on the way.
 */
final class WebPushService implements PushService
{
    private ?WebPush $webPush = null;

    public function __construct(
        private readonly string $publicKey,
        private readonly string $privateKey,
        private readonly string $subject,
    ) {
    }

    public function send(PushDevice $device, string $payload, int $ttl): PushResult
    {
        try {
            $report = $this->webPush()->sendOneNotification(
                Subscription::create([
                    'endpoint' => $device->endpoint,
                    'publicKey' => $device->p256dh,
                    'authToken' => $device->auth,
                    'contentEncoding' => 'aes128gcm',
                ]),
                $payload,
                ['TTL' => $ttl, 'urgency' => 'high'],
            );
            $response = $report->getResponse();
            $error = $response === null
                ? $this->withoutEndpoint($report->getReason(), $device)
                : trim($response->getStatusCode() . ' ' . $response->getReasonPhrase());

            return match (true) {
                $report->isSuccess() => PushResult::sent(),
                $report->isSubscriptionExpired() => PushResult::gone($error),
                default => PushResult::failed($error),
            };
        } catch (Throwable $exception) {
            return PushResult::failed($this->withoutEndpoint($exception->getMessage(), $device));
        }
    }

    private function webPush(): WebPush
    {
        $client = new Psr18Client(HttpClient::create(['timeout' => 10, 'max_duration' => 15]));

        return $this->webPush ??= new WebPush(
            ['VAPID' => [
                'subject' => $this->subject,
                'publicKey' => $this->publicKey,
                'privateKey' => $this->privateKey,
            ]],
            [],
            $client,
            $client,
            $client,
        );
    }

    private function withoutEndpoint(string $text, PushDevice $device): string
    {
        return mb_substr(str_replace($device->endpoint, '<endpoint>', $text), 0, 500);
    }
}
