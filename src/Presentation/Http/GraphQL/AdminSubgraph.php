<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ClearNotificationHistory\ClearNotificationHistory;
use App\Application\ClearNotificationHistory\Data\Cleared;
use App\Application\ClearNotificationHistory\Data\HistoryToClear;
use App\Application\DeleteNotification\Data\Deleted;
use App\Application\DeleteNotification\Data\NotificationToDelete;
use App\Application\DeleteNotification\DeleteNotification;
use App\Application\ReadModel\DeliveryRecord;
use App\Application\ReadModel\NotificationHistory;
use App\Application\ReadModel\Page;
use App\Application\RegisterPushDevice\Data\DeviceToRegister;
use App\Application\RegisterPushDevice\RegisterPushDevice;
use App\Application\SaveEmailAddress\Data\AddressToSave;
use App\Application\SaveEmailAddress\SaveEmailAddress;
use App\Application\SendTestNotification\Data\TestAsked;
use App\Application\SendTestNotification\SendTestNotification;
use App\Application\SetChannelOverride\Data\OverrideToSet;
use App\Application\SetChannelOverride\SetChannelOverride;
use App\Application\UnregisterPushDevice\Data\DeviceToRemove;
use App\Application\UnregisterPushDevice\Data\Unregistered;
use App\Application\UnregisterPushDevice\UnregisterPushDevice;
use App\Application\UpdateNotificationSettings\Data\SettingsToSave;
use App\Application\UpdateNotificationSettings\UpdateNotificationSettings;
use App\Domain\Channels;
use App\Domain\EmailService;
use App\Domain\InvalidDevice;
use App\Domain\InvalidSettings;
use App\Domain\Notification;
use App\Domain\NotificationStatus;
use App\Domain\NotificationStillWaiting;
use App\Domain\PushDevice;
use App\Domain\QuietHours;
use App\Domain\Settings;
use App\Domain\UnknownDevice;
use App\Domain\UnknownNotification;
use DateTimeImmutable;
use DateTimeZone;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph; personal-hub
 * contract/notifications.md): writes run a use case each; reads go to the history's read model.
 * Expected problems come back as `userErrors`; a store that is down (a `BrokenPipe`) is a GraphQL
 * error, as the conventions say. A device's endpoint is never answered.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly NotificationHistory $history,
        private readonly Settings $settings,
        private readonly EmailService $email,
        private readonly PushPublicKey $publicKey,
    ) {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.pushPublicKey' => fn (mixed $root): string => $this->publicKey->key,
                'Query.pushDevices' => fn (mixed $root, array $args): array => $this->devices($args),
                'Query.notifications' => fn (mixed $root, array $args): array => $this->notifications($args),
                'Query.notification' => fn (mixed $root, array $args): ?array => $this->notification(
                    is_string($args['id'] ?? null) ? $args['id'] : '',
                ),
                'Query.notificationSettings' => fn (mixed $root): array => self::settings(
                    $this->settings->quietHours(),
                ),
                'Notification.deliveries' => fn (mixed $notification): array => $this->deliveries(
                    is_array($notification) ? $notification : [],
                ),
                'Mutation.registerPushDevice' => fn (mixed $root, array $args): array => $this->register($args),
                'Mutation.unregisterPushDevice' => fn (mixed $root, array $args): array => $this->unregister($args),
                'Mutation.sendTestNotification' => fn (mixed $root, array $args): array => $this->sendTest($args),
                'Mutation.updateNotificationSettings' => fn (mixed $root, array $args): array
                    => $this->updateSettings($args),
                'Mutation.setNotificationEmail' => fn (mixed $root, array $args): array => $this->setEmail($args),
                'Mutation.setNotificationChannels' => fn (mixed $root, array $args): array
                    => $this->setChannels($args),
                'Mutation.deleteNotification' => fn (mixed $root, array $args): array => $this->delete($args),
                'Mutation.clearNotificationHistory' => fn (): array => $this->clearHistory(),
                'NotificationSettings.emailAddress' => fn (): ?string => $this->settings->emailAddress()?->asString(),
                'NotificationSettings.emailProblem' => fn (): ?string => self::code($this->email->problem()),
                'NotificationSettings.channelOverrides' => fn (): array => $this->overrides(),
                'NotificationSettings.senders' => fn (): array => $this->history->sources(),
            ],
            references: [
                'PushDevice' => fn (array $reference): ?array => $this->deviceById(
                    is_string($reference['id'] ?? null) ? $reference['id'] : '',
                ),
                'Notification' => fn (array $reference): ?array => $this->notification(
                    is_string($reference['id'] ?? null) ? $reference['id'] : '',
                ),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function devices(array $args): array
    {
        [$first, $after] = self::paging($args);

        return self::connection($this->history->devices($first, $after), self::device(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function notifications(array $args): array
    {
        [$first, $after] = self::paging($args);
        $status = is_string($args['status'] ?? null) ? NotificationStatus::tryFrom($args['status']) : null;

        return self::connection($this->history->notifications($first, $after, $status), self::notificationFields(...));
    }

    /** @return array<string, mixed>|null */
    private function notification(string $id): ?array
    {
        $notification = $this->history->notification($id);

        return $notification === null ? null : self::notificationFields($notification);
    }

    /** @return array<string, mixed>|null */
    private function deviceById(string $id): ?array
    {
        foreach ($this->history->devices(100, null)->items as $device) {
            if ($device->id === $id) {
                return self::device($device);
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $notification
     * @return list<array<string, mixed>>
     */
    private function deliveries(array $notification): array
    {
        $id = is_string($notification['id'] ?? null) ? $notification['id'] : '';
        $devices = [];
        foreach ($this->history->devices(100, null)->items as $device) {
            $devices[$device->id] = self::device($device);
        }

        return array_map(static fn (DeliveryRecord $delivery): array => [
            'channel' => strtoupper($delivery->channel->value),
            'device' => $delivery->deviceId === null ? null : ($devices[$delivery->deviceId] ?? null),
            'status' => $delivery->status->value,
            'at' => self::time($delivery->at),
            'error' => $delivery->error,
        ], $this->history->deliveries([$id])[$id] ?? []);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function register(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $text = static fn (string $field): string => is_string($input[$field] ?? null) ? $input[$field] : '';
        $device = $this->pipelines->run(
            RegisterPushDevice::class,
            new DeviceToRegister($text('endpoint'), $text('p256dh'), $text('auth'), $text('name')),
        );

        return match (true) {
            $device instanceof PushDevice => ['pushDevice' => self::device($device), 'userErrors' => []],
            $device instanceof InvalidDevice => ['pushDevice' => null, 'userErrors' => self::userErrors(
                $device->problems,
                'INVALID_DEVICE',
            )],
            $device instanceof BrokenPipe => throw new RuntimeException(
                'The device could not be registered',
                0,
                $device->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function unregister(array $args): array
    {
        $id = is_string($args['id'] ?? null) ? $args['id'] : '';
        $removed = $this->pipelines->run(UnregisterPushDevice::class, new DeviceToRemove($id));

        return match (true) {
            $removed instanceof Unregistered => ['pushDevice' => self::device($removed->device), 'userErrors' => []],
            $removed instanceof UnknownDevice => ['pushDevice' => null, 'userErrors' => [self::notFound('id')]],
            $removed instanceof BrokenPipe => throw new RuntimeException(
                'The device could not be removed',
                0,
                $removed->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function delete(array $args): array
    {
        $id = is_string($args['id'] ?? null) ? $args['id'] : '';
        $deleted = $this->pipelines->run(DeleteNotification::class, new NotificationToDelete($id));

        return match (true) {
            $deleted instanceof Deleted => ['deletedId' => $deleted->id, 'userErrors' => []],
            $deleted instanceof UnknownNotification => ['deletedId' => null, 'userErrors' => [[
                'path' => ['id'],
                'code' => 'NOT_FOUND',
                'message' => 'No notification has this id.',
            ]]],
            $deleted instanceof NotificationStillWaiting => ['deletedId' => null, 'userErrors' => [[
                'path' => ['id'],
                'code' => 'NOT_FINISHED',
                'message' => 'The notification has not gone yet; it can be deleted once it has.',
            ]]],
            $deleted instanceof BrokenPipe => throw new RuntimeException(
                'The notification could not be deleted',
                0,
                $deleted->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private function clearHistory(): array
    {
        $cleared = $this->pipelines->run(ClearNotificationHistory::class, new HistoryToClear());

        return match (true) {
            $cleared instanceof Cleared => ['removed' => $cleared->count, 'userErrors' => []],
            $cleared instanceof BrokenPipe => throw new RuntimeException(
                'The history could not be cleared',
                0,
                $cleared->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function sendTest(array $args): array
    {
        $deviceId = is_string($args['deviceId'] ?? null) ? $args['deviceId'] : null;
        $notification = $this->pipelines->run(
            SendTestNotification::class,
            new TestAsked($deviceId, ($args['byEmail'] ?? false) === true),
        );

        return match (true) {
            $notification instanceof Notification => [
                'notification' => self::notificationFields($notification),
                'userErrors' => [],
            ],
            $notification instanceof UnknownDevice => [
                'notification' => null,
                'userErrors' => [self::notFound('deviceId')],
            ],
            $notification instanceof BrokenPipe => throw new RuntimeException(
                'The test notification could not be kept',
                0,
                $notification->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function updateSettings(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $optional = static fn (string $field): ?string => is_string($input[$field] ?? null) ? $input[$field] : null;
        $settings = $this->pipelines->run(UpdateNotificationSettings::class, new SettingsToSave(
            $optional('quietHoursStart'),
            $optional('quietHoursEnd'),
            $optional('timeZone') ?? '',
        ));

        return match (true) {
            $settings instanceof QuietHours => [
                'notificationSettings' => self::settings($settings),
                'userErrors' => [],
            ],
            $settings instanceof InvalidSettings => ['notificationSettings' => null, 'userErrors' => self::userErrors(
                $settings->problems,
                'INVALID_SETTINGS',
            )],
            $settings instanceof BrokenPipe => throw new RuntimeException(
                'The settings could not be saved',
                0,
                $settings->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array{positive-int, string|null}
     */
    private static function paging(array $args): array
    {
        $first = Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null);

        $after = Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);

        return [max(1, min(100, $first)), $after];
    }

    /**
     * @template T of Notification|PushDevice
     * @param Page<T> $page
     * @param callable(T): array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function connection(Page $page, callable $fields): array
    {
        $last = $page->items === [] ? null : $page->items[array_key_last($page->items)];

        return [
            'nodes' => array_map($fields, $page->items),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->id),
            ],
            'totalCount' => $page->totalCount,
        ];
    }

    /** @return array<string, mixed> */
    private static function device(PushDevice $device): array
    {
        return [
            'id' => $device->id,
            'name' => $device->name,
            'registeredAt' => self::time($device->registeredAt),
            'lastSentAt' => $device->lastSentAt === null ? null : self::time($device->lastSentAt),
            'lastFailedAt' => $device->lastFailedAt === null ? null : self::time($device->lastFailedAt),
        ];
    }

    /** @return array<string, mixed> */
    private static function notificationFields(Notification $notification): array
    {
        return [
            'id' => $notification->id,
            'source' => $notification->source,
            'dedupeKey' => $notification->dedupeKey,
            'title' => $notification->title,
            'text' => $notification->text,
            'link' => $notification->link,
            'urgency' => strtoupper($notification->urgency->value),
            'kind' => $notification->kind->value,
            'group' => $notification->group,
            'sticky' => $notification->sticky,
            'status' => $notification->status->value,
            'requestedAt' => self::time($notification->requestedAt),
            'sentAt' => $notification->sentAt === null ? null : self::time($notification->sentAt),
            'expiresAt' => self::time($notification->expiresAt),
            'reason' => $notification->reason,
            'channels' => self::channels($notification->channels),
        ];
    }

    /** PUSH_THEN_EMAIL for push-then-email. */
    private static function channels(Channels $channels): string
    {
        return strtoupper(str_replace('-', '_', $channels->value));
    }

    /** NOT_GRANTED for not_granted; null stays null. */
    private static function code(?string $reason): ?string
    {
        return $reason === null ? null : strtoupper($reason);
    }

    /** @return list<array{source: string, channels: string}> */
    private function overrides(): array
    {
        $overrides = [];
        foreach ($this->settings->channelOverrides() as $source => $channels) {
            $overrides[] = ['source' => $source, 'channels' => self::channels($channels)];
        }

        return $overrides;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function setEmail(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $saved = $this->pipelines->run(SaveEmailAddress::class, new AddressToSave(
            is_string($input['address'] ?? null) ? $input['address'] : null,
        ));

        return $this->settingsPayload($saved, 'The email address could not be saved');
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function setChannels(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $channels = is_string($input['channels'] ?? null)
            ? strtolower(str_replace('_', '-', $input['channels']))
            : null;
        $saved = $this->pipelines->run(SetChannelOverride::class, new OverrideToSet(
            is_string($input['source'] ?? null) ? $input['source'] : '',
            $channels,
        ));

        return $this->settingsPayload($saved, 'The channels could not be saved');
    }

    /** @return array<string, mixed> */
    private function settingsPayload(object $saved, string $broken): array
    {
        return match (true) {
            $saved instanceof InvalidSettings => [
                'notificationSettings' => null,
                'userErrors' => self::userErrors($saved->problems, 'INVALID_SETTINGS'),
            ],
            $saved instanceof BrokenPipe => throw new RuntimeException($broken, 0, $saved->exception),
            default => ['notificationSettings' => self::settings($this->settings->quietHours()), 'userErrors' => []],
        };
    }

    /** @return array{quietHoursStart: string|null, quietHoursEnd: string|null, timeZone: string} */
    private static function settings(QuietHours $quietHours): array
    {
        return [
            'quietHoursStart' => $quietHours->start,
            'quietHoursEnd' => $quietHours->end,
            'timeZone' => $quietHours->timeZone,
        ];
    }

    /**
     * @param array<string, string> $problems
     * @return list<array{path: list<string>, code: string, message: string}>
     */
    private static function userErrors(array $problems, string $code): array
    {
        $errors = [];
        foreach ($problems as $field => $message) {
            $errors[] = ['path' => ['input', $field], 'code' => $code, 'message' => $message];
        }

        return $errors;
    }

    /** @return array{path: list<string>, code: string, message: string} */
    private static function notFound(string $argument): array
    {
        return ['path' => [$argument], 'code' => 'NOT_FOUND', 'message' => 'No device has this id.'];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
