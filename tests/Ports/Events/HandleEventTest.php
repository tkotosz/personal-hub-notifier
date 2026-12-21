<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Application\RequestNotification\RequestNotification;
use App\Application\WithdrawNotifications\Data\GroupWithdrawn;
use App\Application\WithdrawNotifications\WithdrawNotifications;
use App\Domain\Notification;
use App\Domain\NotificationStatus;
use App\Domain\Urgency;
use App\Presentation\Events\HandleEvent;
use App\Tests\Support\FixedClock;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: a `<service>.notification.requested` or
 * `.withdrawn` event made into its use case's command (its source and data), handled once (a repeat
 * skipped), and a use case that broke thrown, so the message stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testTheEventIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $request = Pipeline::for(NotificationRequested::class)->pipe(
            static function (NotificationRequested $requested) use (&$received): Notification {
                $received[] = $requested;

                return new Notification(
                    'n1',
                    $requested->source,
                    'k',
                    't',
                    null,
                    null,
                    Urgency::Normal,
                    NotificationStatus::Queued,
                    $requested->at,
                    $requested->at,
                );
            },
        );
        $handle = self::handler([RequestNotification::class => $request]);
        $event = new CloudEvent(
            'e1',
            'wornways',
            'wornways.notification.requested',
            ['dedupeKey' => 'k', 'title' => 't'],
        );

        $handle($event);
        $handle($event);
        $handle(new CloudEvent('e2', 'wornways', 'wornways.video.rendered', ['id' => 'v1']));

        self::assertEquals([new NotificationRequested(
            'wornways',
            ['dedupeKey' => 'k', 'title' => 't'],
            new DateTimeImmutable('2026-12-14T09:00:00Z'),
        )], $received);
    }

    public function testAWithdrawnEventIsTheWithdrawUseCasesCommand(): void
    {
        $withdraw = StandIn::giving(new Notification(
            'n1',
            'automations',
            'w1',
            'Done: Lunch',
            null,
            null,
            Urgency::High,
            NotificationStatus::Sent,
            new DateTimeImmutable('2026-12-14T09:00:00Z'),
            new DateTimeImmutable('2026-12-15T09:00:00Z'),
        ));
        $handle = self::handler([WithdrawNotifications::class => $withdraw]);
        $data = ['dedupeKey' => 'w1', 'group' => 'reminder:1', 'title' => 'Done: Lunch'];

        $handle(new CloudEvent('e1', 'automations', 'automations.notification.withdrawn', $data));

        self::assertEquals(
            new GroupWithdrawn('automations', $data, new DateTimeImmutable('2026-12-14T09:00:00Z')),
            $withdraw->received(),
        );
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'RecordRequest');
        $handle = self::handler([RequestNotification::class => StandIn::giving($broke)]);

        try {
            $handle(new CloudEvent('e1', 'wornways', 'wornways.notification.requested', ['dedupeKey' => 'k']));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    /** @param array<class-string, StandIn|Pipeline<NotificationRequested, Notification, BrokenPipe>> $uses */
    private static function handler(array $uses): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with($uses),
            Deduplication::class => new Deduplication($pdo),
            ClockInterface::class => new FixedClock('2026-12-14T09:00:00Z'),
        ])->get(HandleEvent::class);
    }
}
