<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\PushDevice;
use App\Domain\PushResult;
use App\Domain\PushService;
use App\Domain\Urgency;

use function Safe\json_decode;

/**
 * Web Push in the tests: every message kept (device name, payload, TTL, urgency); each device's
 * push service answers what the test set for its name (`answer()`), and accepts otherwise.
 */
final class FakePush implements PushService
{
    /** @var list<array{device: string, payload: array<array-key, mixed>, ttl: int, urgency: Urgency}> */
    public array $sent = [];

    /** @var array<string, list<PushResult>> by device name: the answers to give, in order (the last one repeats) */
    private array $answers = [];

    public function answer(string $deviceName, PushResult ...$answers): void
    {
        $this->answers[$deviceName] = array_values($answers);
    }

    public function send(PushDevice $device, string $payload, int $ttl, Urgency $urgency): PushResult
    {
        $decoded = json_decode($payload, true);
        $this->sent[] = [
            'device' => $device->name,
            'payload' => is_array($decoded) ? $decoded : [],
            'ttl' => $ttl,
            'urgency' => $urgency,
        ];
        $answers = $this->answers[$device->name] ?? [];
        if ($answers === []) {
            return PushResult::sent();
        }
        if (count($answers) > 1) {
            array_shift($this->answers[$device->name]);
        }

        return $answers[0];
    }

    /** @return list<string> the devices messages went to, in order */
    public function devices(): array
    {
        return array_map(static fn (array $sent): string => $sent['device'], $this->sent);
    }
}
