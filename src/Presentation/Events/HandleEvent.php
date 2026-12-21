<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Application\RequestNotification\RequestNotification;
use App\Application\WithdrawNotifications\Data\GroupWithdrawn;
use App\Application\WithdrawNotifications\WithdrawNotifications;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Safe\Exceptions\JsonException;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\json_decode;

/**
 * The way in for events: each event the worker takes from the queue, handled once (deduplicated by
 * its id, in the work's transaction) by the use case for its type, inside a consumer span that
 * continues the trace of the change that recorded it. A use case's `BrokenPipe` throws, so the
 * message goes back on the queue and is tried again in a later round.
 */
final readonly class HandleEvent
{
    public function __construct(
        private Pipelines $pipelines,
        private Deduplication $once,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('notifier')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            $ran = $this->once->once(Subscriptions::QUEUE, $event, $this->work(...));
            $this->logger->info($ran ? 'Event handled' : 'Event seen before: skipped', [
                'eventType' => $event->getType(),
                'eventId' => $event->getId(),
            ]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /** The event's data as decoded JSON (structured CloudEvents carry it decoded; a string is decoded here). */
    private static function data(CloudEventInterface $event): mixed
    {
        $data = $event->getData();
        if (!is_string($data)) {
            return $data;
        }
        try {
            return json_decode($data, true);
        } catch (JsonException) {
            return null;
        }
    }

    /** @throws RuntimeException when the use case's store is down */
    private function work(CloudEventInterface $event): void
    {
        $result = match (true) {
            str_ends_with($event->getType(), '.notification.requested') => $this->pipelines->run(
                RequestNotification::class,
                new NotificationRequested($event->getSource(), self::data($event), $this->clock->now()),
            ),
            str_ends_with($event->getType(), '.notification.withdrawn') => $this->pipelines->run(
                WithdrawNotifications::class,
                new GroupWithdrawn($event->getSource(), self::data($event), $this->clock->now()),
            ),
            default => null, // bound by mistake: nothing to do
        };
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }
}
