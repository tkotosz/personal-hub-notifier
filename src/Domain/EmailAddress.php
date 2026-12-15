<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** The address notifications are emailed to (and from): one address, no name, no list. */
final readonly class EmailAddress
{
    #[NoThrow]
    private function __construct(private string $address)
    {
    }

    /** The address, or null when the text is none. */
    #[NoThrow]
    public static function from(string $text): ?self
    {
        $address = trim($text);

        return strlen($address) <= 254 && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            ? new self($address)
            : null;
    }

    #[NoThrow]
    public function asString(): string
    {
        return $this->address;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return strtolower($this->address) === strtolower($other->address);
    }
}
