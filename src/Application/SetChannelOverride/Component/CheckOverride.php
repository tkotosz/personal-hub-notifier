<?php

declare(strict_types=1);

namespace App\Application\SetChannelOverride\Component;

use App\Application\SetChannelOverride\Data\OverrideSet;
use App\Application\SetChannelOverride\Data\OverrideToSet;
use App\Domain\Channels;
use App\Domain\InvalidSettings;
use Tkotosz\NoThrow\NoThrow;

/** The override checked: a sender's name (a service's: a-z, 0-9, -, _) and known channels. */
final readonly class CheckOverride
{
    #[NoThrow]
    public function __invoke(OverrideToSet $command): OverrideSet|InvalidSettings
    {
        $source = trim($command->source);
        $allowed = strspn($source, 'abcdefghijklmnopqrstuvwxyz0123456789-_');
        if ($source === '' || strlen($source) > 64 || $allowed !== strlen($source)) {
            return new InvalidSettings(['source' => 'A service name: a-z, 0-9, - and _.']);
        }
        if ($command->channels === null) {
            return new OverrideSet($source, null);
        }
        $channels = Channels::tryFrom($command->channels);

        return $channels === null
            ? new InvalidSettings(['channels' => 'push, email, push-then-email or both.'])
            : new OverrideSet($source, $channels);
    }
}
