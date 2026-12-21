<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * A service withdrawing a group of its notifications (personal-hub contract/notifications.md,
 * "Withdrawing"): checked and cut to the limits. Handled once per source and dedupe key.
 */
final readonly class Withdrawal
{
    /** how long a withdraw message is worth pushing */
    public const string LIFETIME = '+24 hours';

    #[NoThrow]
    private function __construct(
        public string $source,
        public string $dedupeKey,
        public string $group,
        public string $title,
        public ?string $text,
        public DateTimeImmutable $requestedAt,
    ) {
    }

    /** The withdrawal in a `<source>.notification.withdrawn` event's data, or why it can't be made. */
    public static function fromEvent(string $source, mixed $data, DateTimeImmutable $at): self|InvalidRequest
    {
        $data = is_array($data) ? $data : [];
        $key = is_string($data['dedupeKey'] ?? null) ? trim($data['dedupeKey']) : '';
        $group = is_string($data['group'] ?? null) ? trim($data['group']) : '';
        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        $reject = static fn (string $reason): InvalidRequest => new InvalidRequest(
            $source,
            mb_substr($key, 0, NotificationRequest::KEY_MAX),
            NotificationRequest::cut($title, NotificationRequest::TITLE_MAX),
            $reason,
            $at,
        );

        if (trim($source) === '') {
            return $reject('The event has no source');
        }
        if ($key === '' || mb_strlen($key) > NotificationRequest::KEY_MAX) {
            return $reject(
                'dedupeKey is missing, empty or longer than ' . NotificationRequest::KEY_MAX . ' characters',
            );
        }
        if ($group === '' || mb_strlen($group) > NotificationRequest::GROUP_MAX) {
            return $reject('group is missing, empty or longer than ' . NotificationRequest::GROUP_MAX . ' characters');
        }
        if ($title === '') {
            return $reject('title is missing or empty');
        }
        $text = $data['text'] ?? null;
        if ($text !== null && !is_string($text)) {
            return $reject('text is not a string');
        }

        return new self(
            $source,
            $key,
            $group,
            NotificationRequest::cut($title, NotificationRequest::TITLE_MAX),
            $text === null || trim($text) === ''
                ? null
                : NotificationRequest::cut(trim($text), NotificationRequest::TEXT_MAX),
            $at,
        );
    }

    /** When the withdraw message stops being worth pushing. */
    #[NoThrow]
    public function expiresAt(): DateTimeImmutable
    {
        return $this->requestedAt->modify(self::LIFETIME);
    }
}
