<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\DeliverNotifications;

use App\Application\DeliverNotifications\Component\PushMessage;
use App\Domain\InvalidRequest;
use App\Domain\NotificationRequest;
use App\Domain\Withdrawal;
use App\Infrastructure\InMemory\InMemoryNotifier;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

use function Safe\json_decode;

final class PushMessageTest extends TestCase
{
    /** Web Push carries 4096 bytes of encrypted payload; aes128gcm adds a header and a tag of about 100. */
    private const int LIMIT = 4096;

    public function testAWithdrawalIsTheWithdrawMessage(): void
    {
        $at = new DateTimeImmutable('2026-12-22T11:00:00Z');
        $withdrawal = Withdrawal::fromEvent(
            'automations',
            ['dedupeKey' => 'w1', 'group' => 'reminder:1', 'title' => 'Done: Lunch', 'text' => 'Snoozed until 13:00'],
            $at,
        );
        self::assertInstanceOf(Withdrawal::class, $withdrawal);
        $kept = new InMemoryNotifier()->withdraw($withdrawal, true);

        $message = PushMessage::of($kept);

        self::assertSame(
            '{"kind":"withdraw","id":"' . $kept->id . '","group":"automations:reminder:1",'
            . '"title":"Done: Lunch","text":"Snoozed until 13:00"}',
            $message,
        );
    }

    public function testTheLargestMessageStaysFarUnderTheEncryptedPayloadLimit(): void
    {
        $request = NotificationRequest::fromEvent('automations', [
            'dedupeKey' => 'k',
            'title' => str_repeat('é', 100),
            'text' => str_repeat('é', 300),
            'link' => '/' . str_repeat('l', 499),
            'group' => str_repeat('é', 200),
            'sticky' => true,
            'silent' => true,
            'actions' => [
                ['title' => str_repeat('é', 30), 'link' => '/' . str_repeat('a', 499)],
                ['title' => str_repeat('é', 30), 'link' => '/' . str_repeat('b', 499)],
            ],
        ], new DateTimeImmutable('2026-12-22T11:00:00Z'));
        self::assertNotInstanceOf(InvalidRequest::class, $request);

        $message = PushMessage::of(new InMemoryNotifier()->record($request));

        // measured: about 2.9 KB of UTF-8 for the worst case (every character two bytes)
        self::assertLessThan(self::LIMIT * 0.75, strlen($message));
        $decoded = json_decode($message, true);
        self::assertIsArray($decoded);
        self::assertSame('automations:' . str_repeat('é', 200), $decoded['group'] ?? null);
    }
}
