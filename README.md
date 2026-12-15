# notifier

The [personal-hub](https://github.com/tkotosz/personal-hub) platform service that reaches the
owner: it delivers notifications as Web Push messages to the admin app installed on the owner's
devices, and by email from the owner's Gmail. Any service asks for one by publishing a `<service>.notification.requested` event; the
notifier knows nothing about the services and shows what the event says. Its contract is
personal-hub's `contract/notifications.md`. Built with the [Turnout](https://turnout.readthedocs.io/)
framework.

- **Requests** come from the `notifier` queue (bound to `*.notification.requested`): checked and
  kept (queued, rejected with the reason, or a duplicate of an earlier `(source, dedupeKey)`).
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
- `GET /health`, `GET /metrics` (`notifier_…`), JSON logs, traces, migrations in
  `notifier-migrate`, as every personal-hub service.

## Running it

It runs as part of personal-hub's platform (its core `compose.yaml`, the pinned image).

```sh
make test      # Behat and PHPUnit against a PostgreSQL of its own (no platform needed)
make lint      # PHPStan (level max, the layers) and PHPCS
make image     # the release image, tkotosz/personal-hub-notifier:<VERSION>, built locally
make dev       # this checkout's build in personal-hub's running platform (../personal-hub)
make dev-stop  # back to the pinned image
```

In personal-hub, `make contract-verify` checks it with the other services, and its end-to-end
check (`tests/e2e/notifier.test.mjs`) sends a request through the broker.

## Testing

- `features/`: the business rules, one feature per use case (Behat, in-memory stores, a stand-in
  for Web Push and a clock the scenario sets).
- `tests/Unit/`: the request's, the subscription's and the quiet hours' edges.
- `tests/Ports/`: the GraphQL endpoint, the event handler and the Web Push adapter.
- `tests/Contract/`: the in-memory and PostgreSQL stores, the same cases.
- `tests/EndToEnd/`: the booted service: the contract's endpoints, and a test notification
  registered, delivered and read back.
