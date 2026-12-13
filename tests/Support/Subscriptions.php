<?php

declare(strict_types=1);

namespace App\Tests\Support;

use RuntimeException;

use function Safe\openssl_pkey_get_details;
use function Safe\openssl_pkey_new;

/**
 * Made-up push subscriptions for the tests: an endpoint per device name, and keys made the way a
 * browser makes them (an uncompressed P-256 point; 16 random bytes), once per test run.
 */
final class Subscriptions
{
    private static ?string $p256dh = null;
    private static ?string $auth = null;

    public static function endpoint(string $deviceName): string
    {
        return 'https://push.example/' . rawurlencode($deviceName === '' ? 'unnamed' : $deviceName);
    }

    public static function p256dh(): string
    {
        if (self::$p256dh === null) {
            $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
            $ec = openssl_pkey_get_details($key)['ec'] ?? null;
            $ec = is_array($ec) ? $ec : [];
            $x = is_string($ec['x'] ?? null) ? $ec['x'] : throw new RuntimeException('No EC key');
            $y = is_string($ec['y'] ?? null) ? $ec['y'] : throw new RuntimeException('No EC key');
            $point = "\x04" . str_pad($x, 32, "\0", STR_PAD_LEFT) . str_pad($y, 32, "\0", STR_PAD_LEFT);
            self::$p256dh = self::base64url($point);
        }

        return self::$p256dh;
    }

    public static function auth(): string
    {
        return self::$auth ??= self::base64url(random_bytes(16));
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
