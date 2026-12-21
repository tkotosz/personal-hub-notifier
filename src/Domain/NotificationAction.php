<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A button on a notification, checked: a title of 1 to 30 characters (plain text) and an admin link. */
final readonly class NotificationAction
{
    public const int TITLE_MAX = 30;

    #[NoThrow]
    private function __construct(public string $title, public string $link)
    {
    }

    /** The button an entry of the request's `actions` describes, or null when it is not one. */
    public static function from(mixed $entry): ?self
    {
        if (!is_array($entry)) {
            return null;
        }
        $title = $entry['title'] ?? null;
        $link = $entry['link'] ?? null;
        if (!is_string($title) || !is_string($link)) {
            return null;
        }
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX || !NotificationRequest::isAdminLink($link)) {
            return null;
        }

        return new self($title, $link);
    }
}
