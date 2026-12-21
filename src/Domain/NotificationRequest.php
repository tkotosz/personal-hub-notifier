<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Exception;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Safe\Exceptions\PcreException;
use Tkotosz\NoThrow\NoThrow;

use function Safe\preg_match;

/**
 * What a service asks to tell the owner (personal-hub contract/notifications.md): checked and
 * cut to the limits. Delivered once per source and dedupe key.
 */
final readonly class NotificationRequest
{
    public const int KEY_MAX = 200;
    public const int TITLE_MAX = 100;
    public const int TEXT_MAX = 300;
    public const int LINK_MAX = 500;
    public const int GROUP_MAX = 200;
    public const int ACTIONS_MAX = 2;

    /** how long a notification is worth sending when the request says nothing */
    public const string DEFAULT_LIFETIME = '+24 hours';

    #[NoThrow]
    private function __construct(
        public string $source,
        public string $dedupeKey,
        public string $title,
        public ?string $text,
        public ?string $link,
        public Urgency $urgency,
        public DateTimeImmutable $requestedAt,
        public DateTimeImmutable $expiresAt,
        public ?string $deviceId,
        public Channels $channels,
        public ?string $group = null,
        public bool $sticky = false,
        public bool $silent = false,
        /** @var list<NotificationAction> */
        public array $actions = [],
    ) {
    }

    /** The same request going by other channels (the owner's override for its sender). */
    #[NoThrow]
    public function by(Channels $channels): self
    {
        return new self(
            $this->source,
            $this->dedupeKey,
            $this->title,
            $this->text,
            $this->link,
            $this->urgency,
            $this->requestedAt,
            $this->expiresAt,
            $this->deviceId,
            $channels,
            $this->group,
            $this->sticky,
            $this->silent,
            $this->actions,
        );
    }

    /** The request in a `<source>.notification.requested` event's data, or why it can't be sent. */
    public static function fromEvent(string $source, mixed $data, DateTimeImmutable $at): self|InvalidRequest
    {
        $data = is_array($data) ? $data : [];
        $key = is_string($data['dedupeKey'] ?? null) ? trim($data['dedupeKey']) : '';
        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        $reject = static fn (string $reason): InvalidRequest => new InvalidRequest(
            $source,
            mb_substr($key, 0, self::KEY_MAX),
            self::cut($title, self::TITLE_MAX),
            $reason,
            $at,
        );

        if (trim($source) === '') {
            return $reject('The event has no source');
        }
        if ($key === '' || mb_strlen($key) > self::KEY_MAX) {
            return $reject('dedupeKey is missing, empty or longer than ' . self::KEY_MAX . ' characters');
        }
        if ($title === '') {
            return $reject('title is missing or empty');
        }
        $text = $data['text'] ?? null;
        if ($text !== null && !is_string($text)) {
            return $reject('text is not a string');
        }
        $link = $data['link'] ?? null;
        if ($link !== null && (!is_string($link) || !self::isAdminLink($link))) {
            return $reject('link is not a path in the admin app (/…, at most ' . self::LINK_MAX . ' characters)');
        }
        $urgency = $data['urgency'] ?? 'normal';
        $urgency = is_string($urgency) ? Urgency::tryFrom($urgency) : null;
        if ($urgency === null) {
            return $reject('urgency is not low, normal or high');
        }
        $channels = $data['channels'] ?? Channels::PushThenEmail->value;
        $channels = is_string($channels) ? Channels::tryFrom($channels) : null;
        if ($channels === null) {
            return $reject('channels is not push, email, push-then-email or both');
        }
        $group = $data['group'] ?? null;
        if ($group !== null && (!is_string($group) || !self::isGroup(trim($group)))) {
            return $reject('group is not a string of 1 to ' . self::GROUP_MAX . ' characters');
        }
        $group = $group === null ? null : trim($group);
        $sticky = $data['sticky'] ?? false;
        if (!is_bool($sticky)) {
            return $reject('sticky is not true or false');
        }
        $silent = $data['silent'] ?? false;
        if (!is_bool($silent)) {
            return $reject('silent is not true or false');
        }
        $actions = self::actions($data['actions'] ?? []);
        if ($actions === null) {
            return $reject(
                'actions is not a list of at most ' . self::ACTIONS_MAX . ' entries, each with a title of 1 to '
                . NotificationAction::TITLE_MAX . ' characters and a link that is a path in the admin app',
            );
        }
        $expiresAt = $at->modify(self::DEFAULT_LIFETIME);
        if (isset($data['expiresAt'])) {
            $expiresAt = is_string($data['expiresAt']) ? self::time($data['expiresAt']) : null;
            if ($expiresAt === null) {
                return $reject('expiresAt is not an ISO 8601 time');
            }
        }
        $text = $text === null || trim($text) === '' ? null : self::cut(trim($text), self::TEXT_MAX);

        $title = self::cut($title, self::TITLE_MAX);

        return new self(
            $source,
            $key,
            $title,
            $text,
            $link,
            $urgency,
            $at,
            $expiresAt,
            null,
            $channels,
            $group,
            $sticky,
            $silent,
            $actions,
        );
    }

    /**
     * The test notification the owner asks for (by push to one device or to all, or by email): it
     * goes through quiet hours, and no override changes its channel.
     */
    #[NoThrow]
    public static function test(string $key, ?string $deviceId, Channels $channels, DateTimeImmutable $at): self
    {
        return new self(
            'notifier',
            $key,
            'Test notification',
            $channels === Channels::Email ? 'Notifications reach this address.' : 'Notifications reach this device.',
            '/notifications',
            Urgency::High,
            $at,
            $at->modify('+10 minutes'),
            $deviceId,
            $channels,
        );
    }

    /** A path in the admin app: starts with one `/`, no scheme or host, no spaces, at most 500 characters. */
    public static function isAdminLink(string $link): bool
    {
        try {
            return mb_strlen($link) <= self::LINK_MAX && preg_match('#^/(?![/\\\\])[^\s\\\\]*$#u', $link) === 1;
        } catch (PcreException) {
            return false;
        }
    }

    /** The text, cut to `$max` characters with an ellipsis when longer. */
    #[NoThrow]
    public static function cut(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max - 1) . '…';
    }

    private static function isGroup(string $group): bool
    {
        return $group !== '' && mb_strlen($group) <= self::GROUP_MAX;
    }

    /** @return list<NotificationAction>|null the buttons, or null when `actions` is not a valid list of them */
    private static function actions(mixed $actions): ?array
    {
        if (!is_array($actions) || !array_is_list($actions) || count($actions) > self::ACTIONS_MAX) {
            return null;
        }
        $buttons = [];
        foreach ($actions as $entry) {
            $button = NotificationAction::from($entry);
            if ($button === null) {
                return null;
            }
            $buttons[] = $button;
        }

        return $buttons;
    }

    private static function time(string $text): ?DateTimeImmutable
    {
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $text) !== 1) {
                return null;
            }

            return new SafeDateTimeImmutable($text);
        } catch (Exception) {
            return null;
        }
    }
}
