<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ReadModel\NotificationHistory;
use App\Domain\Channel;
use App\Domain\Channels;
use App\Domain\DeliveryStatus;
use App\Domain\EmailAddress;
use App\Domain\InvalidRequest;
use App\Domain\NewPushDevice;
use App\Domain\NotificationAction;
use App\Domain\NotificationKind;
use App\Domain\NotificationRequest;
use App\Domain\Notifications;
use App\Domain\NotificationStatus;
use App\Domain\PushDevices;
use App\Domain\QuietHours;
use App\Domain\Settings;
use App\Domain\Withdrawal;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresNotifications;
use App\Infrastructure\Postgres\PostgresPushDevices;
use App\Infrastructure\Postgres\PostgresSettings;
use App\Tests\Support\Subscriptions;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

use function Safe\json_decode;

/**
 * @phpstan-type Stores array{Notifications&NotificationHistory, PushDevices, Settings, Closure(): list<string>}
 *
 * A contract test: the same cases for the in-memory stores the application tests use and the
 * PostgreSQL ones the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to its own database): each case in a schema of its own, dropped after it.
 */
final class NotifierStoresTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Stores}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $memory = new InMemoryNotifier();

            return [$memory, $memory, $memory, static fn (): array => $memory->announced];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();
            $events = new EventRecorder(new PdoOutbox($pdo), 'notifier');

            return [
                new PostgresNotifications($pdo, $events),
                new PostgresPushDevices($pdo),
                new PostgresSettings($pdo),
                static function () use ($pdo): array {
                    $types = [];
                    $rows = $pdo->query('SELECT type, event FROM outbox ORDER BY recorded_at, id');
                    foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $json = is_array($row) && is_string($row['event'] ?? null) ? $row['event'] : 'null';
                        $event = json_decode($json, true);
                        $types[] = (is_array($row) && is_string($row['type'] ?? null) ? $row['type'] : '')
                            . ' ' . (is_array($event) && is_string($event['subject'] ?? null) ? $event['subject'] : '');
                    }

                    return $types;
                },
            ];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testARequestIsKeptOnceAndARepeatIsADuplicate(Closure $adapter): void
    {
        [$notifications] = $adapter();
        $first = $notifications->record(self::request('wornways', 'video:1', '2026-12-14T09:00:00.001Z'));
        $repeat = $notifications->record(self::request('wornways', 'video:1', '2026-12-14T09:00:00.002Z'));
        $other = $notifications->record(self::request('activities', 'video:1', '2026-12-14T09:00:00.003Z'));

        self::assertSame(NotificationStatus::Queued, $first->status);
        self::assertSame(NotificationStatus::Duplicate, $repeat->status);
        self::assertSame(NotificationStatus::Queued, $other->status);
        self::assertSame(
            [$first->id, $other->id],
            array_map(static fn ($n) => $n->id, $notifications->due(new DateTimeImmutable('2026-12-14T09:00:01Z'), 10)),
        );
        self::assertSame('/videos/1', $first->link);
        self::assertSame('2026-12-15T09:00:00.001', $first->expiresAt->format('Y-m-d\TH:i:s.v'));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAGroupStickySilentAndActionsAreKept(Closure $adapter): void
    {
        [$notifications] = $adapter();

        $kept = $notifications->record(self::request('wornways', 'k1', '2026-12-14T09:00:00.001Z', [
            'group' => 'reminder:1',
            'sticky' => true,
            'silent' => true,
            'actions' => [
                ['title' => 'Done', 'link' => '/r/1/done?a=1&b=é'],
                ['title' => 'Snooze', 'link' => '/r/1/s'],
            ],
        ]));
        $plain = $notifications->record(self::request('wornways', 'k2', '2026-12-14T09:00:00.002Z'));

        self::assertSame(['reminder:1', true, true], [$kept->group, $kept->sticky, $kept->silent]);
        self::assertSame(
            [['Done', '/r/1/done?a=1&b=é'], ['Snooze', '/r/1/s']],
            array_map(static fn (NotificationAction $action): array => [$action->title, $action->link], $kept->actions),
        );
        self::assertSame([null, false, false, []], [$plain->group, $plain->sticky, $plain->silent, $plain->actions]);
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testARejectedRequestIsAnnouncedAndDoesNotTakeTheKey(Closure $adapter): void
    {
        [$notifications, , , $announced] = $adapter();
        $at = new DateTimeImmutable('2026-12-14T09:00:00Z');
        $rejected = $notifications->reject(
            new InvalidRequest('wornways', 'video:1', '', 'title is missing or empty', $at),
        );
        $fixed = $notifications->record(self::request('wornways', 'video:1', '2026-12-14T09:00:01Z'));

        self::assertSame([NotificationStatus::Rejected, '(no title)', 'title is missing or empty'], [
            $rejected->status,
            $rejected->title,
            $rejected->reason,
        ]);
        self::assertSame(NotificationStatus::Queued, $fixed->status);
        self::assertSame(["notifier.notification.failed $rejected->id"], $announced());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testANotificationIsHeldRetriedAndFinished(Closure $adapter): void
    {
        [$notifications, $devices, , $announced] = $adapter();
        $device = $devices->register(self::device('Phone'), new DateTimeImmutable('2026-12-14T08:00:00Z'));
        $notification = $notifications->record(self::request('wornways', 'video:1', '2026-12-14T09:00:00Z'));

        $notifications->hold($notification->id);
        self::assertSame(NotificationStatus::Held, $notifications->notification($notification->id)?->status);

        $notifications->recordDelivery(
            $notification->id,
            Channel::Push,
            $device->id,
            DeliveryStatus::Failed,
            new DateTimeImmutable('2026-12-14T09:00:01Z'),
            '500 Internal Server Error',
        );
        $notifications->retryLater($notification->id, 1, 2, new DateTimeImmutable('2026-12-14T09:00:11Z'));
        self::assertSame([], $notifications->due(new DateTimeImmutable('2026-12-14T09:00:10Z'), 10));
        $due = $notifications->due(new DateTimeImmutable('2026-12-14T09:00:11Z'), 10);
        self::assertSame(1, $due[0]->attempts ?? null);
        self::assertSame(2, $due[0]->emailAttempts ?? null);

        $at = new DateTimeImmutable('2026-12-14T09:00:11Z');
        $notifications->recordDelivery($notification->id, Channel::Push, $device->id, DeliveryStatus::Sent, $at, null);
        $notifications->finish($notification->id, NotificationStatus::Sent, null, $at);

        $kept = $notifications->notification($notification->id);
        self::assertSame(NotificationStatus::Sent, $kept?->status);
        self::assertSame('2026-12-14T09:00:11', $kept->sentAt?->format('Y-m-d\TH:i:s'));
        self::assertSame([$device->id], $notifications->acceptedBy($notification->id));
        self::assertSame(
            [[DeliveryStatus::Failed, '500 Internal Server Error'], [DeliveryStatus::Sent, null]],
            array_map(
                static fn ($delivery) => [$delivery->status, $delivery->error],
                $notifications->deliveries([$notification->id])[$notification->id],
            ),
        );
        self::assertSame([], $notifications->due(new DateTimeImmutable('2026-12-14T10:00:00Z'), 10));
        self::assertSame(["notifier.notification.sent $notification->id"], $announced());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testARemovedDeviceLeavesItsDeliveriesWithoutIt(Closure $adapter): void
    {
        [$notifications, $devices] = $adapter();
        $device = $devices->register(self::device('Tablet'), new DateTimeImmutable('2026-12-14T08:00:00Z'));
        $notification = $notifications->record(self::request('wornways', 'video:1', '2026-12-14T09:00:00Z'));
        $at = new DateTimeImmutable();
        $notifications->recordDelivery(
            $notification->id,
            Channel::Push,
            $device->id,
            DeliveryStatus::Gone,
            $at,
            '410 Gone',
        );

        self::assertTrue($devices->remove($device->id));
        self::assertFalse($devices->remove($device->id));
        self::assertNull($devices->find($device->id));
        $deliveries = $notifications->deliveries([$notification->id])[$notification->id];
        self::assertCount(1, $deliveries);
        self::assertNull($deliveries[0]->deviceId);
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testTheSameEndpointUpdatesTheDevice(Closure $adapter): void
    {
        [$notifications, $devices] = $adapter();
        $phone = $devices->register(self::device('Phone'), new DateTimeImmutable('2026-12-14T08:00:00.001Z'));
        $renamed = $devices->register(
            self::device('Phone', 'My phone'),
            new DateTimeImmutable('2026-12-14T08:00:00.002Z'),
        );
        $laptop = $devices->register(self::device('Laptop'), new DateTimeImmutable('2026-12-14T08:00:00.003Z'));
        $devices->markSent($phone->id, new DateTimeImmutable('2026-12-14T09:00:00Z'));
        $devices->markFailed($phone->id, new DateTimeImmutable('2026-12-14T09:00:01Z'));

        self::assertSame($phone->id, $renamed->id);
        self::assertSame(['My phone', 'Laptop'], array_map(static fn ($d) => $d->name, $devices->all()));
        $page = $notifications->devices(1, null);
        self::assertSame([$laptop->id], array_map(static fn ($d) => $d->id, $page->items));
        self::assertTrue($page->hasNextPage);
        self::assertSame(2, $page->totalCount);
        $rest = $notifications->devices(1, $laptop->id);
        self::assertSame('2026-12-14T09:00:00', $rest->items[0]->lastSentAt?->format('Y-m-d\TH:i:s'));
        self::assertSame('2026-12-14T09:00:01', $rest->items[0]->lastFailedAt?->format('Y-m-d\TH:i:s'));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testOneThatEndedIsRemovedWithItsDeliveriesAWaitingOneIsNot(Closure $adapter): void
    {
        [$notifications, $devices] = $adapter();
        $device = $devices->register(self::device('Phone'), new DateTimeImmutable('2026-12-14T08:00:00Z'));
        $sent = $notifications->record(self::request('a', 'sent', '2026-12-14T09:00:00Z'));
        $at = new DateTimeImmutable('2026-12-14T09:00:01Z');
        $notifications->recordDelivery($sent->id, Channel::Push, $device->id, DeliveryStatus::Sent, $at, null);
        $notifications->finish($sent->id, NotificationStatus::Sent, null, $at);
        $waiting = $notifications->record(self::request('a', 'waiting', '2026-12-14T09:00:00Z'));

        self::assertSame(NotificationStatus::Sent, $notifications->removeEnded($sent->id)?->status);
        self::assertNull($notifications->notification($sent->id));
        self::assertSame([], $notifications->deliveries([$sent->id])[$sent->id] ?? []);

        self::assertSame(NotificationStatus::Queued, $notifications->removeEnded($waiting->id)?->status);
        self::assertNotNull($notifications->notification($waiting->id), 'a waiting one stays');

        self::assertNull($notifications->removeEnded($sent->id), 'gone already');
        self::assertNull($notifications->removeEnded('not-an-id'));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testTheHistoryIsPagedFilteredAndRemovedWhenOld(Closure $adapter): void
    {
        [$notifications] = $adapter();
        $old = $notifications->record(self::request('a', 'old', '2026-09-01T09:00:00Z'));
        $notifications->finish($old->id, NotificationStatus::Sent, null, new DateTimeImmutable('2026-09-01T09:00:01Z'));
        $waiting = $notifications->record(self::request('a', 'waiting', '2026-09-01T10:00:00Z'));
        $new = $notifications->record(self::request('a', 'new', '2026-12-14T09:00:00Z'));

        $page = $notifications->notifications(2, null, null);
        self::assertSame([$new->id, $waiting->id], array_map(static fn ($n) => $n->id, $page->items));
        self::assertTrue($page->hasNextPage);
        self::assertSame(3, $page->totalCount);
        self::assertSame([$old->id], array_map(
            static fn ($n) => $n->id,
            $notifications->notifications(10, null, NotificationStatus::Sent)->items,
        ));
        $afterWaiting = $notifications->notifications(10, $waiting->id, null)->items;
        self::assertSame([$old->id], array_map(static fn ($n) => $n->id, $afterWaiting));

        self::assertSame(1, $notifications->removeBefore(new DateTimeImmutable('2026-09-15T00:00:00Z')));
        self::assertNull($notifications->notification($old->id));
        self::assertNotNull($notifications->notification($waiting->id), 'a waiting one stays');
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testTheSettingsAreTheDefaultUntilSaved(Closure $adapter): void
    {
        [, , $settings] = $adapter();
        self::assertEquals(QuietHours::default(), $settings->quietHours());

        $off = QuietHours::from(null, null, 'UTC');
        self::assertInstanceOf(QuietHours::class, $off);
        $settings->saveQuietHours($off);
        $settings->saveQuietHours($off);

        self::assertEquals($off, $settings->quietHours());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testChannelsAndEmailsAreKept(Closure $adapter): void
    {
        [$notifications] = $adapter();
        $byEmail = self::request('bills', 'bill:1', '2026-12-14T09:00:00Z')->by(Channels::Email);
        $notification = $notifications->record($byEmail);
        $at = new DateTimeImmutable('2026-12-14T09:00:01Z');

        self::assertSame(Channels::Email, $notifications->notification($notification->id)?->channels);
        self::assertSame(
            Channels::PushThenEmail,
            $notifications->record(self::request('bills', 'bill:2', '2026-12-14T09:00:00Z'))->channels,
            'what a sender asks when it says nothing',
        );
        self::assertFalse($notifications->emailed($notification->id));
        $notifications->recordDelivery(
            $notification->id,
            Channel::Email,
            null,
            DeliveryStatus::Failed,
            $at,
            'Gmail answered 500',
        );
        self::assertFalse($notifications->emailed($notification->id), 'a failed email is not one sent');
        $notifications->recordDelivery($notification->id, Channel::Email, null, DeliveryStatus::Sent, $at, null);

        self::assertTrue($notifications->emailed($notification->id));
        self::assertSame([], $notifications->acceptedBy($notification->id), 'an email is no device');
        self::assertSame(
            [[Channel::Email, null, DeliveryStatus::Failed], [Channel::Email, null, DeliveryStatus::Sent]],
            array_map(
                static fn ($delivery) => [$delivery->channel, $delivery->deviceId, $delivery->status],
                $notifications->deliveries([$notification->id])[$notification->id],
            ),
        );
        self::assertSame(['bills'], $notifications->sources());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testTheEmailAddressAndTheOverridesAreKept(Closure $adapter): void
    {
        [, , $settings] = $adapter();
        self::assertNull($settings->emailAddress());
        self::assertSame([], $settings->channelOverrides());

        $settings->saveEmailAddress(EmailAddress::from('owner@example.org'));
        $settings->saveChannelOverride('wornways', Channels::Push);
        $settings->saveChannelOverride('bills', Channels::Both);
        $settings->saveChannelOverride('bills', Channels::Email);
        $settings->saveChannelOverride('matters', Channels::Both);
        $settings->saveChannelOverride('matters', null);

        self::assertSame('owner@example.org', $settings->emailAddress()?->asString());
        // saving the address keeps the default quiet hours
        self::assertEquals(QuietHours::default(), $settings->quietHours());
        self::assertSame(['bills' => Channels::Email, 'wornways' => Channels::Push], $settings->channelOverrides());
        $settings->saveEmailAddress(null);
        self::assertNull($settings->emailAddress());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAWithdrawalEndsWhatWaitsOfItsGroupAndIsKeptAsARowOfItsOwn(Closure $adapter): void
    {
        [$notifications, , , $announced] = $adapter();
        $queued = $notifications->record(self::request('automations', 'a', '2026-12-14T09:00:00.001Z', [
            'group' => 'reminder:1',
        ]));
        $held = $notifications->record(self::request('automations', 'b', '2026-12-14T09:00:00.002Z', [
            'group' => 'reminder:1',
        ]));
        $notifications->hold($held->id);
        $otherGroup = $notifications->record(self::request('automations', 'c', '2026-12-14T09:00:00.003Z', [
            'group' => 'reminder:2',
        ]));
        $otherSource = $notifications->record(self::request('wornways', 'd', '2026-12-14T09:00:00.004Z', [
            'group' => 'reminder:1',
        ]));

        $withdrawal = $notifications->withdraw(
            self::withdrawal('automations', 'w1', 'reminder:1', '2026-12-14T09:00:01Z'),
            true,
        );

        self::assertSame(
            [NotificationStatus::Withdrawn, NotificationStatus::Withdrawn],
            [$notifications->notification($queued->id)?->status, $notifications->notification($held->id)?->status],
        );
        self::assertSame(NotificationStatus::Queued, $notifications->notification($otherGroup->id)?->status);
        self::assertSame(NotificationStatus::Queued, $notifications->notification($otherSource->id)?->status);
        self::assertSame(
            [NotificationKind::Withdrawal, NotificationStatus::Queued, 'reminder:1', 'Done: Lunch', 'Snoozed'],
            [$withdrawal->kind, $withdrawal->status, $withdrawal->group, $withdrawal->title, $withdrawal->text],
        );
        self::assertSame('2026-12-15T09:00:01', $withdrawal->expiresAt->format('Y-m-d\TH:i:s'));
        self::assertSame(
            [$otherGroup->id, $otherSource->id, $withdrawal->id],
            array_map(static fn ($n) => $n->id, $notifications->due(new DateTimeImmutable('2026-12-14T09:00:02Z'), 10)),
        );
        self::assertSame([], $announced());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAWithdrawalThatPushesNothingIsSentAndOneIsNotWithdrawnTwice(Closure $adapter): void
    {
        [$notifications, , , $announced] = $adapter();
        $none = $notifications->withdraw(self::withdrawal('automations', 'w1', 'g', '2026-12-14T09:00:00.001Z'), false);
        $waiting = $notifications->record(self::request('automations', 'a', '2026-12-14T09:00:00.002Z', [
            'group' => 'g',
        ]));
        $repeat = $notifications->withdraw(
            self::withdrawal('automations', 'w1', 'g', '2026-12-14T09:00:00.003Z'),
            true,
        );
        $sameKeyAsARequest = $notifications->withdraw(
            self::withdrawal('automations', 'a', 'g', '2026-12-14T09:00:00.004Z'),
            false,
        );

        self::assertSame([NotificationStatus::Sent, '2026-12-14T09:00:00'], [
            $none->status,
            $none->sentAt?->format('Y-m-d\TH:i:s'),
        ]);
        self::assertSame([], $notifications->deliveries([$none->id])[$none->id]);
        self::assertSame(NotificationStatus::Duplicate, $repeat->status);
        self::assertSame(NotificationStatus::Withdrawn, $notifications->notification($waiting->id)?->status);
        self::assertSame(NotificationStatus::Sent, $sameKeyAsARequest->status);
        self::assertSame([], $announced());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testARejectedWithdrawalIsKeptAndAnnouncesNothing(Closure $adapter): void
    {
        [$notifications, , , $announced] = $adapter();
        $rejected = $notifications->rejectWithdrawal(
            new InvalidRequest(
                'automations',
                'w1',
                '',
                'group is missing',
                new DateTimeImmutable('2026-12-14T09:00:00Z'),
            ),
        );
        $fixed = $notifications->withdraw(self::withdrawal('automations', 'w1', 'g', '2026-12-14T09:00:01Z'), false);

        self::assertSame(
            [NotificationKind::Withdrawal, NotificationStatus::Rejected, '(no title)', 'group is missing'],
            [$rejected->kind, $rejected->status, $rejected->title, $rejected->reason],
        );
        self::assertSame(NotificationStatus::Sent, $fixed->status, 'a rejected one does not take the key');
        self::assertSame([], $announced());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAGroupIsShownOnDevicesWhileTheNewestOfWhatReachedThemIsANotification(Closure $adapter): void
    {
        [$notifications, $devices] = $adapter();
        $device = $devices->register(self::device('Phone'), new DateTimeImmutable('2026-12-14T08:00:00Z'));
        $shown = static fn (string $source = 'automations'): bool => $notifications->shownOnDevices($source, 'g');
        $accept = static fn (string $id) => $notifications->recordDelivery(
            $id,
            Channel::Push,
            $device->id,
            DeliveryStatus::Sent,
            new DateTimeImmutable('2026-12-14T09:00:00Z'),
            null,
        );
        $request = static fn (string $source, string $key, string $at, string $group = 'g') => $notifications->record(
            self::request($source, $key, $at, ['group' => $group]),
        );

        self::assertFalse($shown(), 'nothing of the group yet');

        $first = $request('automations', 'a', '2026-12-14T09:00:00.001Z');
        $request('automations', 'b', '2026-12-14T09:00:00.002Z', 'other');
        self::assertFalse($shown(), 'queued: no device took it');

        $accept($first->id);
        $request('wornways', 'c', '2026-12-14T09:00:00.003Z');
        self::assertTrue($shown(), 'another source\'s group is its own');
        self::assertFalse($shown('wornways'));

        $second = $request('automations', 'd', '2026-12-14T09:00:00.004Z');
        $notifications->finish(
            $second->id,
            NotificationStatus::Failed,
            'No device accepted it',
            new DateTimeImmutable('2026-12-14T09:00:05Z'),
        );
        $request('automations', 'a', '2026-12-14T09:00:00.005Z');
        self::assertTrue($shown(), 'a newer one that failed, or a duplicate, replaces nothing');

        $notifications->withdraw(self::withdrawal('automations', 'w1', 'g', '2026-12-14T09:00:00.006Z'), true);
        self::assertFalse($shown(), 'withdrawn after it');

        $request('automations', 'e', '2026-12-14T09:00:00.007Z');
        self::assertFalse($shown(), 'a newer one never delivered');

        $third = $request('automations', 'f', '2026-12-14T09:00:00.008Z');
        $accept($third->id);
        self::assertTrue($shown(), 'a newer one a device took');
    }

    public function testARequestIsKeptInsideTheTransactionTheConsumerOpened(): void
    {
        $pdo = self::postgres();
        $notifications = new PostgresNotifications($pdo, new EventRecorder(new PdoOutbox($pdo), 'notifier'));

        $pdo->beginTransaction();
        $kept = $notifications->record(self::request('matters', 'reminder:1', '2026-12-14T09:00:00Z'));
        $rejected = $notifications->reject(
            new InvalidRequest('matters', 'reminder:2', '', 'title is missing or empty', new DateTimeImmutable()),
        );
        self::assertTrue($pdo->inTransaction(), 'the transaction stays the consumer\'s');
        $pdo->rollBack();

        self::assertNull($notifications->notification($kept->id), 'rolled back with the consumer\'s work');
        self::assertNull($notifications->notification($rejected->id));
    }

    /** @param array<string, mixed> $more */
    private static function request(string $source, string $key, string $at, array $more = []): NotificationRequest
    {
        $request = NotificationRequest::fromEvent(
            $source,
            ['dedupeKey' => $key, 'title' => "Title $key", 'link' => '/videos/1', ...$more],
            new DateTimeImmutable($at),
        );

        return $request instanceof NotificationRequest ? $request : throw new LogicException('Not a request');
    }

    private static function withdrawal(string $source, string $key, string $group, string $at): Withdrawal
    {
        $withdrawal = Withdrawal::fromEvent(
            $source,
            ['dedupeKey' => $key, 'group' => $group, 'title' => 'Done: Lunch', 'text' => 'Snoozed'],
            new DateTimeImmutable($at),
        );

        return $withdrawal instanceof Withdrawal ? $withdrawal : throw new LogicException('Not a withdrawal');
    }

    private static function device(string $endpointName, ?string $name = null): NewPushDevice
    {
        $device = NewPushDevice::from(
            Subscriptions::endpoint($endpointName),
            Subscriptions::p256dh(),
            Subscriptions::auth(),
            $name ?? $endpointName,
        );

        return $device instanceof NewPushDevice ? $device : throw new LogicException('Not a device');
    }

    private static function postgres(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
