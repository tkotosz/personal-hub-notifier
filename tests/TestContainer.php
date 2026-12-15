<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ReadModel\NotificationHistory;
use App\Domain\AdminAddress;
use App\Domain\EmailService;
use App\Domain\Notifications;
use App\Domain\PushDevices;
use App\Domain\PushService;
use App\Domain\Settings;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Presentation\Http\GraphQL\PushPublicKey;
use App\Tests\Support\FakeEmail;
use App\Tests\Support\FakePush;
use App\Tests\Support\FixedClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the notifier's
 * data in memory in place of PostgreSQL, stand-ins for Web Push and for email (not connected
 * until a test connects it), a clock the test sets, and an
 * SQLite database in memory with the tables the health and metrics endpoints read: what the
 * application tests (Behat calls `create()` for each scenario, behat.php), the port tests and the
 * end-to-end tests run on. No broker: nothing here sends or takes events.
 */
final class TestContainer
{
    public const string PUBLIC_KEY
        = 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM';

    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $notifier = new InMemoryNotifier();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryNotifier::class => $notifier,
            Notifications::class => $notifier,
            NotificationHistory::class => $notifier,
            PushDevices::class => $notifier,
            Settings::class => $notifier,
            FakePush::class => $push = new FakePush(),
            PushService::class => $push,
            FakeEmail::class => $email = new FakeEmail(),
            EmailService::class => $email,
            AdminAddress::class => new AdminAddress('https://admin.example.org'),
            FixedClock::class => $clock = new FixedClock(),
            ClockInterface::class => $clock,
            PushPublicKey::class => new PushPublicKey(self::PUBLIC_KEY),
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE notifications (id TEXT PRIMARY KEY, status TEXT)');
        $pdo->exec('CREATE TABLE push_devices (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
