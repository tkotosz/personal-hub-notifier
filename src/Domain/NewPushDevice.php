<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

use function Safe\preg_match;

/** A push subscription to register, checked: an https endpoint, base64url keys, a name of 1 to 60 characters. */
final readonly class NewPushDevice
{
    public const int NAME_MAX = 60;
    public const int ENDPOINT_MAX = 2000;

    #[NoThrow]
    private function __construct(
        public string $endpoint,
        public string $p256dh,
        public string $auth,
        public string $name,
    ) {
    }

    /** The subscription, or the fields that are wrong. */
    public static function from(string $endpoint, string $p256dh, string $auth, string $name): self|InvalidDevice
    {
        $problems = [];
        if (preg_match('#^https://[^\s/]+/\S*$#', $endpoint) !== 1 || strlen($endpoint) > self::ENDPOINT_MAX) {
            $problems['endpoint'] = 'An https URL of the push service, at most ' . self::ENDPOINT_MAX . ' characters.';
        }
        if (preg_match('/^[A-Za-z0-9_-]{40,}={0,2}$/', $p256dh) !== 1) {
            $problems['p256dh'] = 'The subscription\'s P-256 public key, base64url.';
        }
        if (preg_match('/^[A-Za-z0-9_-]{16,}={0,2}$/', $auth) !== 1) {
            $problems['auth'] = 'The subscription\'s auth secret, base64url.';
        }
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            $problems['name'] = 'A name of 1 to ' . self::NAME_MAX . ' characters.';
        }

        return $problems === [] ? new self($endpoint, $p256dh, $auth, $name) : new InvalidDevice($problems);
    }
}
