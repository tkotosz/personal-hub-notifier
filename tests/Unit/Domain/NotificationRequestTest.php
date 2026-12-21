<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidRequest;
use App\Domain\NotificationRequest;
use App\Domain\Urgency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

final class NotificationRequestTest extends TestCase
{
    public function testARequestIsReadWithItsDefaults(): void
    {
        $at = new DateTimeImmutable('2026-12-14T09:00:00Z');

        $request = NotificationRequest::fromEvent('wornways', [
            'dedupeKey' => ' video:1 ',
            'title' => 'Video ready',
            'text' => '  ',
            'link' => '/videos/01a2',
        ], $at);

        self::assertInstanceOf(NotificationRequest::class, $request);
        self::assertSame(['video:1', 'Video ready', null, '/videos/01a2', Urgency::Normal], [
            $request->dedupeKey,
            $request->title,
            $request->text,
            $request->link,
            $request->urgency,
        ]);
        self::assertSame('2026-12-15T09:00:00', $request->expiresAt->format('Y-m-d\TH:i:s'));
    }

    public function testTextIsCutWithAnEllipsis(): void
    {
        $request = NotificationRequest::fromEvent('a', [
            'dedupeKey' => 'k',
            'title' => 't',
            'text' => str_repeat('é', 301),
        ], new DateTimeImmutable());

        self::assertInstanceOf(NotificationRequest::class, $request);
        self::assertSame(str_repeat('é', 299) . '…', $request->text);
    }

    public function testAnExpiryIsAnIsoTime(): void
    {
        $request = NotificationRequest::fromEvent('a', [
            'dedupeKey' => 'k',
            'title' => 't',
            'expiresAt' => '2026-12-14T10:00:00.000Z',
            'urgency' => 'high',
        ], new DateTimeImmutable('2026-12-14T09:00:00Z'));

        self::assertInstanceOf(NotificationRequest::class, $request);
        self::assertSame('2026-12-14T10:00:00', $request->expiresAt->format('Y-m-d\TH:i:s'));
        self::assertSame(Urgency::High, $request->urgency);
    }

    private const string KEY = 'dedupeKey is missing, empty or longer than 200 characters';
    private const string ACTIONS = 'actions is not a list of at most 2 entries, each with a title of 1 to 30'
        . ' characters and a link that is a path in the admin app';
    private const string LINK = 'link is not a path in the admin app (/…, at most 500 characters)';

    /** @return iterable<string, array{mixed, string}> */
    public static function invalid(): iterable
    {
        yield 'no data' => [null, self::KEY];
        yield 'a key too long' => [['dedupeKey' => str_repeat('k', 201), 'title' => 't'], self::KEY];
        yield 'no title' => [['dedupeKey' => 'k'], 'title is missing or empty'];
        yield 'text not a string' => [['dedupeKey' => 'k', 'title' => 't', 'text' => 5], 'text is not a string'];
        yield 'an outside link' => [['dedupeKey' => 'k', 'title' => 't', 'link' => 'https://x.example/'], self::LINK];
        yield 'a protocol-relative link' => [
            ['dedupeKey' => 'k', 'title' => 't', 'link' => '//x.example/'],
            self::LINK,
        ];
        yield 'a link with a space' => [['dedupeKey' => 'k', 'title' => 't', 'link' => '/a b'], self::LINK];
        yield 'an unknown urgency' => [
            ['dedupeKey' => 'k', 'title' => 't', 'urgency' => 'now'],
            'urgency is not low, normal or high',
        ];
        yield 'a group that is not a string' => [
            ['dedupeKey' => 'k', 'title' => 't', 'group' => 5],
            'group is not a string of 1 to 200 characters',
        ];
        yield 'a group of 201 characters' => [
            ['dedupeKey' => 'k', 'title' => 't', 'group' => str_repeat('g', 201)],
            'group is not a string of 1 to 200 characters',
        ];
        yield 'actions that are not a list' => [
            ['dedupeKey' => 'k', 'title' => 't', 'actions' => ['a' => ['title' => 'Done', 'link' => '/a']]],
            self::ACTIONS,
        ];
        yield 'an action that is not an entry' => [
            ['dedupeKey' => 'k', 'title' => 't', 'actions' => ['Done']],
            self::ACTIONS,
        ];
        yield 'an action title of 31 characters' => [
            ['dedupeKey' => 'k', 'title' => 't', 'actions' => [['title' => str_repeat('t', 31), 'link' => '/a']]],
            self::ACTIONS,
        ];
        yield 'an expiry that is no time' => [
            ['dedupeKey' => 'k', 'title' => 't', 'expiresAt' => 'tomorrow'],
            'expiresAt is not an ISO 8601 time',
        ];
    }

    #[DataProvider('invalid')]
    public function testAnInvalidRequestSaysWhy(mixed $data, string $reason): void
    {
        $request = NotificationRequest::fromEvent('wornways', $data, new DateTimeImmutable());

        self::assertInstanceOf(InvalidRequest::class, $request);
        self::assertSame($reason, $request->reason);
        self::assertSame('wornways', $request->source);
    }

    public function testTheLimitsOfGroupAndActionsAreAccepted(): void
    {
        $action = ['title' => str_repeat('t', 30), 'link' => '/' . str_repeat('l', 499)];

        $request = NotificationRequest::fromEvent('a', [
            'dedupeKey' => 'k',
            'title' => 't',
            'group' => str_repeat('g', 200),
            'actions' => [$action, $action],
        ], new DateTimeImmutable());

        self::assertInstanceOf(NotificationRequest::class, $request);
        self::assertCount(2, $request->actions);
        self::assertSame(200, mb_strlen((string) $request->group));
    }

    public function testAnEventWithoutASourceIsRejected(): void
    {
        $request = NotificationRequest::fromEvent(' ', ['dedupeKey' => 'k', 'title' => 't'], new DateTimeImmutable());

        self::assertInstanceOf(InvalidRequest::class, $request);
        self::assertSame('The event has no source', $request->reason);
    }
}
