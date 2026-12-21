<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidRequest;
use App\Domain\Withdrawal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class WithdrawalTest extends TestCase
{
    public function testAWithdrawalIsReadTrimmedAndExpiresInADay(): void
    {
        $withdrawal = Withdrawal::fromEvent('automations', [
            'dedupeKey' => ' w1 ',
            'group' => ' reminder:1 ',
            'title' => ' Done: Lunch ',
            'text' => '  ',
        ], new DateTimeImmutable('2026-12-22T11:00:00Z'));

        self::assertInstanceOf(Withdrawal::class, $withdrawal);
        self::assertSame(['w1', 'reminder:1', 'Done: Lunch', null], [
            $withdrawal->dedupeKey,
            $withdrawal->group,
            $withdrawal->title,
            $withdrawal->text,
        ]);
        self::assertSame('2026-12-23T11:00:00', $withdrawal->expiresAt()->format('Y-m-d\TH:i:s'));
    }

    public function testTitleAndTextAreCutWithAnEllipsis(): void
    {
        $withdrawal = Withdrawal::fromEvent('a', [
            'dedupeKey' => 'k',
            'group' => 'g',
            'title' => str_repeat('é', 101),
            'text' => str_repeat('é', 301),
        ], new DateTimeImmutable());

        self::assertInstanceOf(Withdrawal::class, $withdrawal);
        self::assertSame(str_repeat('é', 99) . '…', $withdrawal->title);
        self::assertSame(str_repeat('é', 299) . '…', $withdrawal->text);
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function invalid(): iterable
    {
        $valid = ['dedupeKey' => 'k', 'group' => 'g', 'title' => 't'];
        yield 'no key' => [
            [...$valid, 'dedupeKey' => ' '],
            'dedupeKey is missing, empty or longer than 200 characters',
        ];
        yield 'long key' => [
            [...$valid, 'dedupeKey' => str_repeat('k', 201)],
            'dedupeKey is missing, empty or longer than 200 characters',
        ];
        yield 'no group' => [
            ['dedupeKey' => 'k', 'title' => 't'],
            'group is missing, empty or longer than 200 characters',
        ];
        yield 'long group' => [
            [...$valid, 'group' => str_repeat('g', 201)],
            'group is missing, empty or longer than 200 characters',
        ];
        yield 'group not a string' => [
            [...$valid, 'group' => 5],
            'group is missing, empty or longer than 200 characters',
        ];
        yield 'no title' => [[...$valid, 'title' => ''], 'title is missing or empty'];
        yield 'text not a string' => [[...$valid, 'text' => 5], 'text is not a string'];
        yield 'no data' => [[], 'dedupeKey is missing, empty or longer than 200 characters'];
    }

    /** @param array<array-key, mixed> $data */
    #[DataProvider('invalid')]
    public function testAWrongWithdrawalIsRejectedWithTheReason(array $data, string $reason): void
    {
        $withdrawal = Withdrawal::fromEvent('automations', $data, new DateTimeImmutable());

        self::assertInstanceOf(InvalidRequest::class, $withdrawal);
        self::assertSame($reason, $withdrawal->reason);
    }
}
