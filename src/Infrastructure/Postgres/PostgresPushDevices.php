<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ReadModel\Page;
use App\Domain\NewPushDevice;
use App\Domain\PushDevice;
use App\Domain\PushDevices;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

use function Safe\preg_match;

/** The registered devices in the service's PostgreSQL database (`migrations/001-notifier.sql`). */
final readonly class PostgresPushDevices implements PushDevices
{
    public function __construct(private PDO $pdo)
    {
    }

    public function register(NewPushDevice $device, DateTimeImmutable $at): PushDevice
    {
        $this->query(
            'INSERT INTO push_devices (id, name, endpoint, p256dh, auth, registered_at)'
            . ' VALUES (:id, :name, :endpoint, :p256dh, :auth, :at) ON CONFLICT (endpoint)'
            . ' DO UPDATE SET name = EXCLUDED.name, p256dh = EXCLUDED.p256dh, auth = EXCLUDED.auth',
            [
                'id' => Uuid7::at($at),
                'name' => $device->name,
                'endpoint' => $device->endpoint,
                'p256dh' => $device->p256dh,
                'auth' => $device->auth,
                'at' => Times::write($at),
            ],
        );

        return $this->list($this->query('SELECT ' . self::columns() . ' FROM push_devices WHERE endpoint = :endpoint', [
            'endpoint' => $device->endpoint,
        ]))[0] ?? throw new RuntimeException('The device just registered is not there');
    }

    public function find(string $id): ?PushDevice
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
            return null;
        }

        return $this->list($this->query(
            'SELECT ' . self::columns() . ' FROM push_devices WHERE id = CAST(:id AS uuid)',
            ['id' => $id],
        ))[0] ?? null;
    }

    public function all(): array
    {
        return $this->list($this->query('SELECT ' . self::columns() . ' FROM push_devices ORDER BY id', []));
    }

    public function remove(string $id): bool
    {
        return $this->find($id) !== null
            && $this->query('DELETE FROM push_devices WHERE id = CAST(:id AS uuid)', ['id' => $id])->rowCount() > 0;
    }

    public function markSent(string $id, DateTimeImmutable $at): void
    {
        $this->query('UPDATE push_devices SET last_sent_at = :at WHERE id = CAST(:id AS uuid)', [
            'at' => Times::write($at),
            'id' => $id,
        ]);
    }

    public function markFailed(string $id, DateTimeImmutable $at): void
    {
        $this->query('UPDATE push_devices SET last_failed_at = :at WHERE id = CAST(:id AS uuid)', [
            'at' => Times::write($at),
            'id' => $id,
        ]);
    }

    /**
     * Newest first.
     *
     * @param positive-int $first
     * @return Page<PushDevice>
     */
    public function page(int $first, ?string $afterId): Page
    {
        $values = ['limit' => $first + 1];
        if ($afterId !== null) {
            $values['after'] = $afterId;
        }
        $items = $this->list($this->query(
            'SELECT ' . self::columns() . ' FROM push_devices'
            . ($afterId === null ? '' : ' WHERE id < CAST(:after AS uuid)') . ' ORDER BY id DESC LIMIT :limit',
            $values,
        ));
        $total = $this->query('SELECT COUNT(*) FROM push_devices', [])->fetchColumn();

        return new Page(array_slice($items, 0, $first), count($items) > $first, (int) $total);
    }

    private static function columns(): string
    {
        return 'id, name, endpoint, p256dh, auth, ' . implode(', ', array_map(
            Times::select(...),
            ['registered_at', 'last_sent_at', 'last_failed_at'],
        ));
    }

    /** @return list<PushDevice> */
    private function list(PDOStatement $rows): array
    {
        $devices = [];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row = is_array($row) ? $row : [];
            $text = static fn (string $column): string => is_string($row[$column] ?? null) ? $row[$column] : '';
            $devices[] = new PushDevice(
                $text('id'),
                $text('name'),
                $text('endpoint'),
                $text('p256dh'),
                $text('auth'),
                Times::read($row['registered_at'] ?? null) ?? throw new RuntimeException('A stored device has no time'),
                Times::read($row['last_sent_at'] ?? null),
                Times::read($row['last_failed_at'] ?? null),
            );
        }

        return $devices;
    }

    /** @param array<string, int|string> $values */
    private function query(string $sql, array $values): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $name => $value) {
                $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $statement->execute();

            return $statement;
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'The devices could not be read or saved: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }
}
