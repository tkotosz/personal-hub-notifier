<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Application\RequestNotification\RequestNotification;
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
 * A port test of the way in for events: a `<service>.notification.requested` event made into the
 * use case's command (its source and data), handled once (a repeat skipped), and a use case that
 * broke thrown, so the message stays on the queue.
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
        $handle = self::handler($request);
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

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'RecordRequest');
        $handle = self::handler(StandIn::giving($broke));

        try {
            $handle(new CloudEvent('e1', 'wornways', 'wornways.notification.requested', ['dedupeKey' => 'k']));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    /** @param StandIn|Pipeline<NotificationRequested, Notification, BrokenPipe> $request */
    private static function handler(StandIn|Pipeline $request): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([RequestNotification::class => $request]),
            Deduplication::class => new Deduplication($pdo),
            ClockInterface::class => new FixedClock('2026-12-14T09:00:00Z'),
        ])->get(HandleEvent::class);
    }
}
