<?php

declare(strict_types=1);

namespace App\Application\ReadModel;

use Tkotosz\NoThrow\NoThrow;

/**
 * A page of a list: its items, whether more follow, and how many there are in all.
 *
 * @template T of object
 */
final readonly class Page
{
    /** @param list<T> $items */
    #[NoThrow]
    public function __construct(public array $items, public bool $hasNextPage, public int $totalCount)
    {
    }
}
