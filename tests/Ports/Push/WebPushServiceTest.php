<?php

declare(strict_types=1);

namespace App\Tests\Ports\Push;

use App\Domain\DeliveryStatus;
use App\Domain\PushDevice;
use App\Domain\Urgency;
use App\Infrastructure\WebPush\WebPushService;
use App\Tests\Support\Subscriptions;
use Minishlink\WebPush\VAPID;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * A port test of Web Push: a message for a real subscription key (made here) encrypted and sent;
 * a push service that can't be reached is a failure whose text never carries the endpoint (a
 * capability URL).
 */
final class WebPushServiceTest extends TestCase
{
    public function testAnUnreachablePushServiceIsAFailureWithoutTheEndpoint(): void
    {
        $vapid = VAPID::createVapidKeys();
        self::assertIsString($vapid['publicKey']);
        self::assertIsString($vapid['privateKey']);
        $push = new WebPushService($vapid['publicKey'], $vapid['privateKey'], 'https://admin.example');
        $device = new PushDevice(
            '01a28000-0000-7000-8000-000000000001',
            'Phone',
            'https://127.0.0.1:9/push/secret-capability',
            Subscriptions::p256dh(),
            Subscriptions::auth(),
            new DateTimeImmutable(),
        );

        $result = $push->send($device, '{"title":"Test"}', 60, Urgency::High);

        self::assertSame(DeliveryStatus::Failed, $result->status);
        self::assertNotNull($result->error);
        self::assertStringNotContainsString('secret-capability', $result->error);
    }
}
