<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** The admin app's address (`https://admin.<domain>`): a notification's link in an email is made full with it. */
final readonly class AdminAddress
{
    #[NoThrow]
    public function __construct(public string $url)
    {
    }

    /** The link (an admin path) as a full address. */
    #[NoThrow]
    public function of(string $link): string
    {
        return rtrim($this->url, '/') . $link;
    }
}
