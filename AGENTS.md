# notifier: a personal-hub platform service built with Turnout

See `README.md` for how it is laid out, run and checked. It meets personal-hub's service contract
(`../personal-hub/docs/architecture.md`, section 7) and its own contract,
`../personal-hub/contract/notifications.md`; `make contract-verify` in personal-hub checks it.
Everything runs in containers (`make test`, `make lint` on their own; `make dev` in the running
platform): the image has the PHP extensions the service needs (amqp, gmp, pdo_pgsql, opentelemetry).

- A platform service: personal-hub's core `compose.yaml` runs it from the pinned image
  `tkotosz/personal-hub-notifier:<VERSION>` (the Makefile's `VERSION`), with its settings from
  personal-hub's `bin/platform-services` (`var/platform-services/notifier.env`: the database, the
  broker user, the VAPID key pair). Its labels are there, not here: keep
  `personal-hub.events.publishes` / `.consumes` in step with what the code records and with
  `Subscriptions`.

- Hub conventions as plain code: `src/Presentation/Http/GraphQL/` (the subgraph, resolvers
  running use cases; expected problems as `userErrors`, a `BrokenPipe` as a GraphQL error),
  `src/Presentation/Http/Operations/` (health, metrics, tool file), `src/Presentation/Events/`
  (the queue's bindings and the handler: one use case per event type, deduplicated by event id),
  `src/Presentation/Cli/` (`db:migrate`, `worker:run`), `config/services.php` (database, broker,
  outbox, logger, Web Push). A change that records an event records it through `EventRecorder`
  inside the change's own transaction (`PostgresNotifications::finish()`).
- A device's endpoint is a capability URL: never in the API, a log or an error text
  (`WebPushService` strips it).

- Layers: `src/Domain/` (the model, the interfaces of what it needs), `src/Application/<UseCase>/`
  (a use case: a command in, a domain result or domain errors out; `Data/`, `Component/`,
  `Error/`, and `ReadModel/` for one that only reads), `src/Infrastructure/` (adapters of the
  domain's interfaces and of the read models, listed in the adapters' phpat rule), and the ways in,
  `src/Presentation/Http/` and `src/Presentation/Cli/`. Dependencies point inward, checked by
  PHPStan (`tests/Architecture/Layers.php`, phpat): what the inner layers may use is listed;
  a package or PHP class a layer needs is added there, on purpose.
- The application over HTTP is one pipeline (`src/Presentation/Http/Api.php`): endpoints named in
  `Pipeline::choose(...)` by class, listed by hand, then what is left answered. Nothing is found
  by scanning: an endpoint answers requests only once `Api` names it. Console commands are listed
  by hand in `src/Presentation/Cli/Cli.php`.
- An endpoint, a use case, a command, and a flow several share, is a class making its pipeline:
  the flow returned by `__invoke()`, its `@return` naming the errors it can give, its steps named
  by class (`->pipe(KeepDevice::class)`). The kernel has the container make every class named; a
  class's dependencies go in its own constructor, never passed along.
- A console command is marked `#[Command('group:name', …)]`: from its input class (constructor
  parameters marked `#[Argument]` / `#[Option]`) to an `Outcome`, every error answered
  (`SomethingBroke` last).
- Steps are small classes with typed `__invoke()`. A domain error is a value returned, never an
  exception thrown.
- A value with a rule is a value object (`NewPushDevice`, `QuietHours`: a private constructor,
  `from()` giving the value or a domain error); what holds one holds a valid one. Every
  dependency is required: no optional constructor argument with a default object.
- PHP's functions that fail by returning `false` are called as their `Safe\` versions
  (`use function Safe\fopen;`); PHPStan reports one that isn't. An adapter catches Safe's
  exceptions and throws what its interface promises. Where `false` is an answer, PHP's own
  function stays, the rule silenced on that line with the reason.
- The container builds classes from their constructors. `config/services.php` defines only what
  it can't build: an interface's class, a class built from settings.
- Tests, five kinds, one example of each to copy (README "Testing"):
  - business rules only as scenarios in `features/` (Behat, the `application` suite: the use
    cases on the application's container with the in-memory adapters, `tests/TestContainer.php`),
    in the business's words; one feature and one context per use case (`tests/Application/`),
    shared contexts for steps more than one feature uses, the last use case's result in
    `LastResult`, every context listed in `behat.php`; no base contexts; contexts take services as
    typed step or constructor parameters (Behat autowires them; no container lookups in steps),
    check with `webmozart/assert`;
  - unit tests (`tests/Unit/`) for a component's edges;
  - a port test for each endpoint and command (`tests/Ports/`): the translation only, the use
    case replaced by a stand-in (`StandIn::giving(...)`, `Pipelines::with([UseCase::class => ...])`):
    the command it received, and each result and error answered;
  - a contract test for each interface the application tests fake (`tests/Contract/`): the same
    cases for the in-memory and the real adapter, through a data provider;
  - end to end (`tests/EndToEnd/`): a few, through the booted kernel.
  A behavior is tested at one level only.
- `composer.lock` is committed. CI (`.github/workflows/ci.yml`) installs from it and audits it
  (`composer audit --locked`), weekly too. `.github/workflows/image.yml` publishes the image on a
  `vX.Y.Z` tag. Composer runs on the host (it needs git for the VCS repositories): `composer require … --ignore-platform-req=ext-amqp
  --ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-pdo_pgsql`.
- Check every change with `make test` (Behat, PHPUnit; a PostgreSQL of its own) and `make lint` (PHPStan level max,
  strict rules, the layers; PHPCS: PSR-12, and classes imported with `use`, root-namespace ones
  too: `use RuntimeException;`, never `\RuntimeException`; `vendor/bin/phpcbf` fixes what it
  reports, long lines are wrapped by hand).
