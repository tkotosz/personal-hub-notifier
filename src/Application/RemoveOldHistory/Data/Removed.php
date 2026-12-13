<?php

declare(strict_types=1);

namespace App\Application\RemoveOldHistory\Data;

use Tkotosz\NoThrow\NoThrow;

final readonly class Removed
{
    #[NoThrow]
    public function __construct(public int $count)
    {
    }
}
