# notifier

The [personal-hub](https://github.com/tkotosz/personal-hub) platform service that reaches the
owner: it delivers notifications as Web Push messages to the admin app installed on the owner's
devices, and by email from the owner's Gmail. Any service asks for one by publishing a `<service>.notification.requested` event; the
notifier knows nothing about the services and shows what the event says. Its contract is
personal-hub's `contract/notifications.md`. Built with the [Turnout](https://turnout.readthedocs.io/)
framework.

- **Requests** come from the `notifier` queue (bound to `*.notification.requested`): checked and
  kept (queued, rejected with the reason, or a duplicate of an earlier `(source, dedupeKey)`).
- **Withdrawals** come from the same queue (bound to `*.notification.withdrawn`): what of the sender's
  group still waits ends as `WITHDRAWN`; when the group's newest notification was pushed to a device,
  a withdraw message goes to every device at once (a row of its own in the history, `kind`
  `WITHDRAWAL`; no events).
- **Delivery** happens in the worker's rounds: what is due goes to every registered device
  (`minishlink/web-push`, VAPID); low and normal ones wait out the quiet hours (22:00 to 07:00 in
  Budapest by default); refused by every device, a notification is tried again after 10 seconds,
  1 minute and 5 minutes, then fails; a device whose subscription is gone (404, 410) is removed.
  `notifier.notification.sent` / `.failed` announce the outcome.
- **Email** (contract, "Channels"): a request asks for `push`, `email`, `push-then-email` (the
  default: email once push gave up, or at once without a device) or `both`; the owner's choice
  per sender wins. Sent through the Gmail API (`users.messages.send`) with the token of the Gmail
  connection granted to the notifier (`public/connections.yaml`: `gmail.send` only; personal-hub's
  connections service), from and to the owner's address (a setting). Without a connection email is
  unavailable and push takes over; a failing email is tried again like a push.
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): the VAPID public key, the
  devices (register, remove, test), the settings (quiet hours, the email address, the channels per
  sender), the history (90 days) with the channel of each delivery.
- **Tools for Claude** (`mcp-tools/admin.graphql`): `notifier_list_notifications`,
  `notifier_send_test`.
- `GET /health`, `GET /metrics` (`notifier_…`), JSON logs (`runId` beside `traceId` on the line
  of a step that threw), traces with a span for every Turnout run and stage
  (`tkotosz/turnout-opentelemetry`), migrations in `notifier-migrate`, as every personal-hub
  service.
- **Failed runs** kept to replay: see below.

## Checking it

```sh
make test      # Behat and PHPUnit against a PostgreSQL of its own (no platform needed)
make lint      # PHPStan (level max, the layers) and PHPCS
```

In personal-hub, `make contract-verify` checks it with the other services, and its end-to-end
check (`tests/e2e/notifier.test.mjs`) sends a request through the broker.

## The image

`tkotosz/personal-hub-notifier:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/mcp-tools/admin.graphql`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `SERVICE_TOKEN` | Its identity towards the hub's connections service |
| `CONNECTIONS_URL` | That service, default `http://connections:8080` |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | The Web Push key pair. A new pair cuts off every device until it registers again |
| `VAPID_SUBJECT` | Who push services can write to, a `mailto:` or `https:` address |
| `ADMIN_URL` | The admin app's address, default `VAPID_SUBJECT` |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: takes the events, delivers the notifications, runs the scheduled jobs |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `notifier-traces` on the hub.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the event handler
or a scheduled job) is kept as a file in `var/traces/`, on the volume `notifier-traces`
(personal-hub's `services/notifier.yaml`, on all three containers; it lasts across deploys). Only the failed
runs, without values (requests and data may be personal): what ran, on which rail, how long, and
what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`). The run's file is `var/traces/<pipeline>/<runId>.json`, its
pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch notifier <run id>` copies them into its `var/runs/notifier/`), then, here, on the
host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/notifier   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/notifier   # as text
```

Locally the runs stay in the local platform's volume: in personal-hub, `docker compose exec
notifier vendor/bin/turnout runs --failed`.

## Testing

- `features/`: the business rules, one feature per use case (Behat, in-memory stores, a stand-in
  for Web Push and a clock the scenario sets).
- `tests/Unit/`: the request's, the subscription's and the quiet hours' edges.
- `tests/Ports/`: the GraphQL endpoint, the event handler and the Web Push adapter.
- `tests/Contract/`: the in-memory and PostgreSQL stores, the same cases.
- `tests/EndToEnd/`: the booted service: the contract's endpoints, and a test notification
  registered, delivered and read back.
- `tests/Architecture/`: the layers (phpat, in PHPStan) and the conventions (every context listed
  in `behat.php`, every endpoint in `Api`, every command in `Cli`).
