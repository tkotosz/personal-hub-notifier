<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `notifier_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the devices, the history by
 * status, and the notifications waiting (queued, held by quiet hours).
 */
final readonly class MetricsEndpoint
{
    private const array STATUSES
        = ['QUEUED', 'HELD', 'SENT', 'FAILED', 'EXPIRED', 'NO_DEVICE', 'REJECTED', 'DUPLICATE', 'WITHDRAWN'];

    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        $byStatus = array_fill_keys(self::STATUSES, 0);
        $rows = $this->pdo->query('SELECT status, COUNT(*) AS count FROM notifications GROUP BY status');
        foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row = is_array($row) ? $row : [];
            $status = is_string($row['status'] ?? null) ? $row['status'] : '';
            if (isset($byStatus[$status])) {
                $byStatus[$status] = is_numeric($row['count'] ?? null) ? (int) $row['count'] : 0;
            }
        }
        $lines = [
            '# HELP notifier_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE notifier_outbox_pending gauge',
            'notifier_outbox_pending ' . $this->count('outbox'),
            '# HELP notifier_push_devices Devices registered for notifications.',
            '# TYPE notifier_push_devices gauge',
            'notifier_push_devices ' . $this->count('push_devices'),
            '# HELP notifier_notifications_waiting Notifications queued or held by quiet hours.',
            '# TYPE notifier_notifications_waiting gauge',
            'notifier_notifications_waiting ' . ($byStatus['QUEUED'] + $byStatus['HELD']),
            '# HELP notifier_notifications Notifications in the history (90 days), by status.',
            '# TYPE notifier_notifications gauge',
        ];
        foreach ($byStatus as $status => $count) {
            $lines[] = sprintf('notifier_notifications{status="%s"} %d', $status, $count);
        }

        return implode("\n", $lines) . "\n";
    }

    /** @param 'outbox'|'push_devices' $table */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
