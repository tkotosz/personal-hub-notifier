<?php

declare(strict_types=1);

namespace App\Application\RemoveOldHistory\Data;

use Tkotosz\NoThrow\NoThrow;

final readonly class HistoryCleanup
{
    public const int KEPT_DAYS = 90;

    #[NoThrow]
    public function __construct()
    {
    }
}
