<?php

declare(strict_types=1);

use App\Application\ReadModel\NotificationHistory;
use App\Domain\AdminAddress;
use App\Domain\EmailService;
use App\Domain\Notifications;
use App\Domain\PushDevices;
use App\Domain\PushService;
use App\Domain\Settings;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Gmail\GmailEmailService;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresNotifications;
use App\Infrastructure\Postgres\PostgresPushDevices;
use App\Infrastructure\Postgres\PostgresSettings;
use App\Infrastructure\WebPush\WebPushService;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\GraphQL\PushPublicKey;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables: personal-hub's bin/platform-services writes DATABASE_URL,
// MESSAGE_BROKER_URL, SERVICE_TOKEN and the VAPID key pair into var/platform-services/notifier.env,
// which the platform's compose.yaml passes on (with VAPID_SUBJECT and ADMIN_URL).

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (personal-hub's bin/platform-services writes it)");
// a setting with a default
$optional = static fn (Container $c, string $name, string $default): string => $c->get(Environment::class)
    ->variable($name) ?? $default;

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the notifications, the devices and the settings, kept and read in PostgreSQL
    Notifications::class => PostgresNotifications::class,
    NotificationHistory::class => PostgresNotifications::class,
    PushDevices::class => PostgresPushDevices::class,
    Settings::class => PostgresSettings::class,
    ClockInterface::class => SystemClock::class,

    // Web Push with the platform's VAPID key pair (made once by personal-hub's bin/platform-services)
    PushService::class => static fn (Container $c): PushService => new WebPushService(
        $required($c, 'VAPID_PUBLIC_KEY'),
        $required($c, 'VAPID_PRIVATE_KEY'),
        $required($c, 'VAPID_SUBJECT'),
    ),
    PushPublicKey::class => static fn (Container $c): PushPublicKey => new PushPublicKey(
        $required($c, 'VAPID_PUBLIC_KEY'),
    ),

    // email through the owner's Gmail, with the token of the connection granted to the notifier
    // (personal-hub's connections service); a link in an email is made full with the admin app's
    // address (VAPID_SUBJECT is that address too)
    HttpClientInterface::class => static fn (): HttpClientInterface => HttpClient::create(),
    Connections::class => static fn (Container $c): Connections => new Connections(
        $c->get(HttpClientInterface::class),
        $required($c, 'SERVICE_TOKEN'),
        $c->get(ClockInterface::class),
        $optional($c, 'CONNECTIONS_URL', 'http://connections:8080'),
    ),
    EmailService::class => GmailEmailService::class,
    AdminAddress::class => static fn (Container $c): AdminAddress => new AdminAddress(
        $optional($c, 'ADMIN_URL', $required($c, 'VAPID_SUBJECT')),
    ),

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id; handled once per event (Deduplication)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'notifier',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),
    Deduplication::class => static fn (Container $c): Deduplication => new Deduplication($c->get(PDO::class)),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'notifier',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'notifier'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume in personal-hub's compose.yaml). The tests keep none
    // (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (OTEL_* in personal-hub's compose.yaml):
    // a run's span is a child of the span current when it starts (the request's, an event's
    // consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
