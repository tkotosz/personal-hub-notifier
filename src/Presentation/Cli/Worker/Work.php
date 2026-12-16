<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\DeliverNotifications\Data\Delivered;
use App\Application\DeliverNotifications\Data\DeliveryRound;
use App\Application\DeliverNotifications\DeliverNotifications;
use App\Application\RemoveOldHistory\Data\HistoryCleanup;
use App\Application\RemoveOldHistory\Data\Removed;
use App\Application\RemoveOldHistory\RemoveOldHistory;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Closure;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use PDOException;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, the requests waiting
 * on the notifier's queue kept, then what is due delivered (DeliverNotifications); once an hour
 * the history older than 90 days removed. A round starts by asking the database and is skipped
 * while it does not answer. A round that fails is logged and the next one tries again (a broker
 * restarting, a database busy). After each round it reports, so a stop (Ctrl+C, SIGTERM from
 * `docker stop`) ends it between rounds.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private Pipelines $pipelines,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        $failed = new FailedRounds();
        $cleanedAt = 0;
        for ($round = 1;; ++$round) {
            $answers = $this->onRootContext($this->databaseAnswers(...));
            $result = $answers ? $this->onRootContext(fn (): ?array => $this->round($relay, $consumer)) : null;
            if ($result === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($result !== null) {
                $failed->none();
            }
            [$sent, $handled] = $result ?? [0, 0];
            $delivered = $answers ? $this->onRootContext($this->deliver(...)) : 0;
            if ($answers && time() - $cleanedAt >= 3600) {
                $this->onRootContext($this->removeOldHistory(...));
                $cleanedAt = time();
            }
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0 && $delivered === 0) {
                sleep($input->pause);
            }
        }
    }

    /**
     * Work on the root context (a round, a scheduled job): its spans (the outbox's queries, an
     * event's consumer span, a job's run) start traces of their own, and its log lines name no
     * trace. The worker's run has a span too (the container's Observer), open as long as the
     * worker runs: work inside it would make the worker's whole life one trace.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function onRootContext(Closure $work): mixed
    {
        $scope = Context::getRoot()->activate();
        try {
            return $work();
        } finally {
            $scope->detach();
        }
    }

    /**
     * Whether the database answers, asked before a round's work. While it restarts (a platform
     * deploy can recreate it) the delivery would break and be kept as a failed run, and "Something
     * broke" would page for a restart. A round skipped counts as failed (FailedRounds): the
     * connection stays broken in this process, so after LIMIT of them the worker starts again with
     * a new one.
     */
    private function databaseAnswers(): bool
    {
        try {
            $this->pdo->query('SELECT 1');

            return true;
        } catch (PDOException $exception) {
            $this->logger->warning(
                'Database unreachable, round skipped: {message}',
                ['message' => $exception->getMessage()],
            );

            return false;
        }
    }

    /** How many notifications the round sent, held, retried or ended. */
    private function deliver(): int
    {
        $delivered = $this->pipelines->run(DeliverNotifications::class, new DeliveryRound());
        if (!$delivered instanceof Delivered) {
            $this->logger->error('Delivering notifications failed: {message}', [
                'message' => $delivered->exception->getMessage(),
                'exception' => $delivered->exception,
            ]);

            return 0;
        }
        if ($delivered->sent > 0 || $delivered->retrying > 0 || $delivered->ended > 0) {
            $this->logger->info('Notifications delivered', [
                'sent' => $delivered->sent,
                'held' => $delivered->held,
                'retrying' => $delivered->retrying,
                'ended' => $delivered->ended,
            ]);
        }

        // held ones wait for the quiet hours to end: not a reason to skip the pause
        return $delivered->total() - $delivered->held;
    }

    private function removeOldHistory(): void
    {
        $removed = $this->pipelines->run(RemoveOldHistory::class, new HistoryCleanup());
        if ($removed instanceof Removed) {
            if ($removed->count > 0) {
                $this->logger->info('Old history removed', ['count' => $removed->count]);
            }

            return;
        }
        $this->logger->error('Removing old history failed: {message}', [
            'message' => $removed->exception->getMessage(),
            'exception' => $removed->exception,
        ]);
    }

    /** @return array{int, int}|null how many events it sent, and handled; null when the round failed */
    private function round(OutboxRelay $relay, AmqpConsumer $consumer): ?array
    {
        $sent = 0;
        $handled = 0;
        try {
            // at most 100 of each a round, so a stop never waits long
            $sent = $relay->relay(100);
            $handled = $consumer->receive($this->handle, 100);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0 || $handled > 0) {
            $this->logger->info('Worker round', ['sent' => $sent, 'handled' => $handled]);
        }

        return [$sent, $handled];
    }
}
