<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ReadModel\DeliveryRecord;
use App\Application\ReadModel\NotificationHistory;
use App\Application\ReadModel\Page;
use App\Domain\Channel;
use App\Domain\Channels;
use App\Domain\DeliveryStatus;
use App\Domain\InvalidRequest;
use App\Domain\Notification;
use App\Domain\NotificationAction;
use App\Domain\NotificationKind;
use App\Domain\NotificationRequest;
use App\Domain\Notifications;
use App\Domain\NotificationStatus;
use App\Domain\Urgency;
use App\Domain\Withdrawal;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;
use Safe\Exceptions\JsonException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_match;

/**
 * The notifications, their deliveries and the devices' list in the service's PostgreSQL database
 * (`migrations/001-notifier.sql`). A change that ends a notification and its
 * `notifier.notification.sent` or `.failed` event (into the outbox table, through the same
 * connection) are saved in one transaction.
 */
final readonly class PostgresNotifications implements Notifications, NotificationHistory
{
    private const string COLUMNS
        = 'id, source, dedupe_key, title, text, link, urgency, status, attempts, device_id, reason, channels,'
        . ' email_attempts, group_name, sticky, silent, actions, kind';

    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function record(NotificationRequest $request): Notification
    {
        return $this->transaction(function () use ($request): Notification {
            $id = Uuid7::at($request->requestedAt);
            $insert = $this->pdo->prepare(
                'INSERT INTO notifications (id, source, dedupe_key, title, text, link, urgency, status, requested_at,'
                . ' expires_at, device_id, channels, group_name, sticky, silent, actions)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                . " ON CONFLICT (source, kind, dedupe_key) WHERE status NOT IN ('DUPLICATE', 'REJECTED') DO NOTHING",
            );
            $values = [
                $id,
                $request->source,
                $request->dedupeKey,
                $request->title,
                $request->text,
                $request->link,
                $request->urgency->value,
                NotificationStatus::Queued->value,
                Times::write($request->requestedAt),
                Times::write($request->expiresAt),
                $request->deviceId,
                $request->channels->value,
                $request->group,
                $request->sticky ? 't' : 'f',
                $request->silent ? 't' : 'f',
                json_encode(array_map(
                    static fn (NotificationAction $action): array
                        => ['title' => $action->title, 'link' => $action->link],
                    $request->actions,
                ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];
            $insert->execute($values);
            if ($insert->rowCount() === 0) {
                // asked before: kept once more as a duplicate (the history shows the sender repeating itself)
                $values[7] = NotificationStatus::Duplicate->value;
                $this->pdo->prepare(
                    'INSERT INTO notifications (id, source, dedupe_key, title, text, link, urgency, status,'
                    . ' requested_at, expires_at, device_id, channels, group_name, sticky, silent, actions, reason)'
                    . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                )->execute([...$values, 'Asked for before (the same source and dedupeKey)']);
            }

            return $this->find($id) ?? throw new RuntimeException('The notification just kept is not there');
        });
    }

    public function reject(InvalidRequest $request): Notification
    {
        return $this->transaction(function () use ($request): Notification {
            $id = Uuid7::at($request->requestedAt);
            $this->pdo->prepare(
                'INSERT INTO notifications (id, source, dedupe_key, title, urgency, status, requested_at, expires_at,'
                . ' reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            )->execute([
                $id,
                $request->source,
                $request->dedupeKey,
                $request->title === '' ? '(no title)' : $request->title,
                Urgency::Normal->value,
                NotificationStatus::Rejected->value,
                Times::write($request->requestedAt),
                Times::write($request->requestedAt),
                $request->reason,
            ]);
            $this->announce($id, NotificationStatus::Rejected);

            return $this->find($id) ?? throw new RuntimeException('The notification just kept is not there');
        });
    }

    public function withdraw(Withdrawal $withdrawal, bool $push): Notification
    {
        return $this->transaction(function () use ($withdrawal, $push): Notification {
            $id = Uuid7::at($withdrawal->requestedAt);
            $values = [
                $id,
                $withdrawal->source,
                $withdrawal->dedupeKey,
                $withdrawal->title,
                $withdrawal->text,
                Urgency::High->value,
                $push ? NotificationStatus::Queued->value : NotificationStatus::Sent->value,
                Times::write($withdrawal->requestedAt),
                Times::write($withdrawal->expiresAt()),
                $push ? null : Times::write($withdrawal->requestedAt),
                Channels::Push->value,
                $withdrawal->group,
                NotificationKind::Withdrawal->value,
            ];
            $columns = 'id, source, dedupe_key, title, text, urgency, status, requested_at, expires_at, sent_at,'
                . ' channels, group_name, kind';
            $insert = $this->pdo->prepare(
                "INSERT INTO notifications ($columns) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                . " ON CONFLICT (source, kind, dedupe_key) WHERE status NOT IN ('DUPLICATE', 'REJECTED') DO NOTHING",
            );
            $insert->execute($values);
            if ($insert->rowCount() === 0) {
                $values[6] = NotificationStatus::Duplicate->value;
                $values[9] = null;
                $this->pdo->prepare(
                    "INSERT INTO notifications ($columns, reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                )->execute([...$values, 'Withdrawn before (the same source and dedupeKey)']);
            } else {
                $this->pdo->prepare(
                    'UPDATE notifications SET status = ?, reason = ?, next_attempt_at = NULL'
                    . " WHERE source = ? AND group_name = ? AND kind = ? AND status IN ('QUEUED', 'HELD')",
                )->execute([
                    NotificationStatus::Withdrawn->value,
                    'Its sender withdrew the group',
                    $withdrawal->source,
                    $withdrawal->group,
                    NotificationKind::Notification->value,
                ]);
            }

            return $this->find($id) ?? throw new RuntimeException('The withdrawal just kept is not there');
        });
    }

    public function rejectWithdrawal(InvalidRequest $request): Notification
    {
        return $this->transaction(function () use ($request): Notification {
            $id = Uuid7::at($request->requestedAt);
            $this->pdo->prepare(
                'INSERT INTO notifications (id, source, dedupe_key, title, urgency, status, requested_at, expires_at,'
                . ' reason, kind) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            )->execute([
                $id,
                $request->source,
                $request->dedupeKey,
                $request->title === '' ? '(no title)' : $request->title,
                Urgency::Normal->value,
                NotificationStatus::Rejected->value,
                Times::write($request->requestedAt),
                Times::write($request->requestedAt),
                $request->reason,
                NotificationKind::Withdrawal->value,
            ]);

            return $this->find($id) ?? throw new RuntimeException('The withdrawal just kept is not there');
        });
    }

    public function shownOnDevices(string $source, string $group): bool
    {
        return $this->query(
            'SELECT kind FROM notifications WHERE source = :source AND group_name = :group'
            . " AND status NOT IN ('DUPLICATE', 'REJECTED') AND (kind = 'WITHDRAWAL' OR EXISTS ("
            . " SELECT 1 FROM deliveries WHERE notification_id = notifications.id AND status = 'SENT'"
            . ' AND device_id IS NOT NULL)) ORDER BY requested_at DESC, id DESC LIMIT 1',
            ['source' => $source, 'group' => $group],
        )->fetchColumn() === NotificationKind::Notification->value;
    }

    public function due(DateTimeImmutable $now, int $max): array
    {
        return $this->list(
            $this->query(
                'SELECT ' . $this->columns() . " FROM notifications WHERE status IN ('QUEUED', 'HELD')"
                . ' AND (next_attempt_at IS NULL OR next_attempt_at <= :now) ORDER BY requested_at, id LIMIT :max',
                ['now' => Times::write($now), 'max' => $max],
            ),
        );
    }

    public function hold(string $id): void
    {
        $this->query('UPDATE notifications SET status = :held WHERE id = :id', [
            'held' => NotificationStatus::Held->value,
            'id' => $id,
        ]);
    }

    public function retryLater(string $id, int $attempts, int $emailAttempts, DateTimeImmutable $next): void
    {
        $this->query(
            'UPDATE notifications SET status = :queued, attempts = :attempts, email_attempts = :email,'
            . ' next_attempt_at = :next WHERE id = :id',
            [
                'queued' => NotificationStatus::Queued->value,
                'attempts' => $attempts,
                'email' => $emailAttempts,
                'next' => Times::write($next),
                'id' => $id,
            ],
        );
    }

    public function finish(string $id, NotificationStatus $status, ?string $reason, DateTimeImmutable $at): void
    {
        $this->transaction(function () use ($id, $status, $reason, $at): void {
            $this->pdo->prepare(
                'UPDATE notifications SET status = ?, reason = ?, sent_at = ?, next_attempt_at = NULL WHERE id = ?',
            )->execute([$status->value, $reason, $status === NotificationStatus::Sent ? Times::write($at) : null, $id]);
            $this->announce($id, $status);
        });
    }

    public function recordDelivery(
        string $id,
        Channel $channel,
        ?string $deviceId,
        DeliveryStatus $status,
        DateTimeImmutable $at,
        ?string $error,
    ): void {
        $this->query(
            'INSERT INTO deliveries (notification_id, channel, device_id, status, at, error)'
            . ' VALUES (:id, :channel, :device, :status, :at, :error)',
            [
                'id' => $id,
                'channel' => $channel->value,
                'device' => $deviceId,
                'status' => $status->value,
                'at' => Times::write($at),
                'error' => $error,
            ],
        );
    }

    public function acceptedBy(string $id): array
    {
        $rows = $this->query(
            "SELECT DISTINCT device_id FROM deliveries WHERE notification_id = :id AND status = 'SENT'"
            . ' AND device_id IS NOT NULL',
            ['id' => $id],
        )->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_filter($rows, is_string(...)));
    }

    public function emailed(string $id): bool
    {
        return $this->query(
            "SELECT 1 FROM deliveries WHERE notification_id = :id AND channel = 'email' AND status = 'SENT' LIMIT 1",
            ['id' => $id],
        )->fetchColumn() !== false;
    }

    public function sources(): array
    {
        $rows = $this->query('SELECT DISTINCT source FROM notifications ORDER BY source', [])
            ->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_filter($rows, is_string(...)));
    }

    public function removeBefore(DateTimeImmutable $before): int
    {
        return $this->query(
            "DELETE FROM notifications WHERE requested_at < :before AND status NOT IN ('QUEUED', 'HELD')",
            ['before' => Times::write($before)],
        )->rowCount();
    }

    public function removeEnded(string $id): ?Notification
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
            return null;
        }

        return $this->transaction(function () use ($id): ?Notification {
            // Locked, so delivery can't send it between the check and the removal.
            $notification = $this->list($this->query(
                'SELECT ' . $this->columns() . ' FROM notifications WHERE id = CAST(:id AS uuid) FOR UPDATE',
                ['id' => $id],
            ))[0] ?? null;
            if ($notification !== null && !$notification->status->isWaiting()) {
                $this->query('DELETE FROM notifications WHERE id = CAST(:id AS uuid)', ['id' => $id]);
            }

            return $notification;
        });
    }

    public function notifications(int $first, ?string $afterId, ?NotificationStatus $status): Page
    {
        $where = [];
        $values = ['limit' => $first + 1];
        if ($afterId !== null) {
            $where[] = 'id < CAST(:after AS uuid)';
            $values['after'] = $afterId;
        }
        if ($status !== null) {
            $where[] = 'status = :status';
            $values['status'] = $status->value;
        }
        $filter = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $items = $this->list($this->query(
            'SELECT ' . $this->columns() . ' FROM notifications' . $filter . ' ORDER BY id DESC LIMIT :limit',
            $values,
        ));
        $total = $this->query(
            'SELECT COUNT(*) FROM notifications' . ($status === null ? '' : ' WHERE status = :status'),
            $status === null ? [] : ['status' => $status->value],
        )->fetchColumn();

        return new Page(array_slice($items, 0, $first), count($items) > $first, (int) $total);
    }

    public function notification(string $id): ?Notification
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) === 1
            ? $this->find($id)
            : null;
    }

    public function deliveries(array $ids): array
    {
        $deliveries = array_fill_keys($ids, []);
        if ($ids === []) {
            return $deliveries;
        }
        $marks = implode(', ', array_fill(0, count($ids), 'CAST(? AS uuid)'));
        try {
            $rows = $this->pdo->prepare(
                'SELECT notification_id, channel, device_id, status, ' . Times::select('at') . ', error FROM deliveries'
                . " WHERE notification_id IN ($marks) ORDER BY at",
            );
            $rows->execute($ids);
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $row = is_array($row) ? $row : [];
                $deliveries[self::string($row, 'notification_id')][] = new DeliveryRecord(
                    is_string($row['device_id'] ?? null) ? $row['device_id'] : null,
                    DeliveryStatus::tryFrom(self::string($row, 'status')) ?? DeliveryStatus::Failed,
                    Times::read($row['at'] ?? null) ?? throw new RuntimeException('A stored delivery has no time'),
                    is_string($row['error'] ?? null) ? $row['error'] : null,
                    Channel::tryFrom(self::string($row, 'channel')) ?? Channel::Push,
                );
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('The deliveries could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return $deliveries;
    }

    public function devices(int $first, ?string $afterId): Page
    {
        return new PostgresPushDevices($this->pdo)->page($first, $afterId);
    }

    private function find(string $id): ?Notification
    {
        return $this->list($this->query(
            'SELECT ' . $this->columns() . ' FROM notifications WHERE id = CAST(:id AS uuid)',
            ['id' => $id],
        ))[0] ?? null;
    }

    private function columns(): string
    {
        return self::COLUMNS . ', ' . implode(', ', array_map(
            Times::select(...),
            ['requested_at', 'expires_at', 'sent_at'],
        ));
    }

    /** @return list<Notification> */
    private function list(PDOStatement $rows): array
    {
        $notifications = [];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row = is_array($row) ? $row : [];
            $notifications[] = new Notification(
                self::string($row, 'id'),
                self::string($row, 'source'),
                self::string($row, 'dedupe_key'),
                self::string($row, 'title'),
                is_string($row['text'] ?? null) ? $row['text'] : null,
                is_string($row['link'] ?? null) ? $row['link'] : null,
                Urgency::tryFrom(self::string($row, 'urgency')) ?? Urgency::Normal,
                NotificationStatus::tryFrom(self::string($row, 'status'))
                    ?? throw new RuntimeException('A stored notification has an unknown status'),
                Times::read($row['requested_at'] ?? null) ?? throw new RuntimeException('A notification has no time'),
                Times::read($row['expires_at'] ?? null) ?? throw new RuntimeException('A notification has no expiry'),
                Times::read($row['sent_at'] ?? null),
                is_string($row['reason'] ?? null) ? $row['reason'] : null,
                is_int($row['attempts'] ?? null) ? $row['attempts'] : (int) self::string($row, 'attempts'),
                is_string($row['device_id'] ?? null) ? $row['device_id'] : null,
                Channels::tryFrom(self::string($row, 'channels')) ?? Channels::Push,
                is_int($row['email_attempts'] ?? null)
                    ? $row['email_attempts']
                    : (int) self::string($row, 'email_attempts'),
                is_string($row['group_name'] ?? null) ? $row['group_name'] : null,
                $row['sticky'] === true,
                $row['silent'] === true,
                self::actions($row['actions'] ?? null),
                NotificationKind::tryFrom(self::string($row, 'kind')) ?? NotificationKind::Notification,
            );
        }

        return $notifications;
    }

    private function announce(string $id, NotificationStatus $status): void
    {
        $notification = $this->find($id) ?? throw new RuntimeException('The notification to announce is not there');
        if ($notification->kind === NotificationKind::Withdrawal) {
            return;
        }
        if ($status === NotificationStatus::Sent) {
            $this->events->record('notifier.notification.sent', $id, [
                'id' => $id,
                'source' => $notification->source,
                'dedupeKey' => $notification->dedupeKey,
            ]);
        } elseif ($status->isFailure()) {
            $this->events->record('notifier.notification.failed', $id, [
                'id' => $id,
                'source' => $notification->source,
                'dedupeKey' => $notification->dedupeKey,
                'status' => $status->value,
            ]);
        }
    }

    /**
     * The work in a transaction: its own, or the one already open (the event consumer handles an
     * event inside its deduplication transaction, so the request and the "handled" mark are saved
     * together); the one who opened it commits or rolls back.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $result = $work();
            if ($own) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBackIfOpen();
            }
            throw new RuntimeException(
                'The notifications could not be saved: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }

    /** A transaction this store opened, rolled back (beginTransaction may have failed: then none is open). */
    private function rollBackIfOpen(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** @param array<string, int|string|null> $values */
    private function query(string $sql, array $values): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $name => $value) {
                $statement->bindValue($name, $value, match (true) {
                    is_int($value) => PDO::PARAM_INT,
                    $value === null => PDO::PARAM_NULL,
                    default => PDO::PARAM_STR,
                });
            }
            $statement->execute();

            return $statement;
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'The notifications could not be read: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }

    /** @return list<NotificationAction> the stored buttons (a JSON list of { title, link }) */
    private static function actions(mixed $stored): array
    {
        try {
            $entries = is_string($stored) ? json_decode($stored, true) : [];
        } catch (JsonException) {
            $entries = [];
        }
        $actions = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            $action = NotificationAction::from($entry);
            if ($action !== null) {
                $actions[] = $action;
            }
        }

        return $actions;
    }

    /** @param array<array-key, mixed> $row */
    private static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
