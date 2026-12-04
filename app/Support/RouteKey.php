<?php

namespace App\Support;

/**
 * Encrypted ids for page addresses: /admin/activities/{key}, /participant/activities/{key} instead of the number.
 * Deterministic (one AES block, key derived from the app key): the same record always gets the same key, so links
 * stay stable and pages can compare them; a changed or made-up key does not decrypt and is a "not found".
 *
 *   RouteKey::encode(27, 'activity')  // "pQ3v…" (22 characters, URL-safe)
 *   RouteKey::decode($key, 'activity') // 27, or null
 */
class RouteKey
{
    private const CIPHER = 'aes-256-ecb';

    public static function encode(int $id, string $type): string
    {
        $encrypted = openssl_encrypt($type.':'.$id, self::CIPHER, self::secret(), OPENSSL_RAW_DATA);

        return rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');
    }

    /** The id inside a key of that type, or null when the key is not a valid one. */
    public static function decode(string $key, string $type): ?int
    {
        if ($key === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            return null;
        }

        $raw = base64_decode(strtr($key, '-_', '+/'), true);
        $plain = $raw === false ? false : openssl_decrypt($raw, self::CIPHER, self::secret(), OPENSSL_RAW_DATA);
        if (! is_string($plain) || ! str_starts_with($plain, $type.':')) {
            return null;
        }

        $id = substr($plain, strlen($type) + 1);

        return ctype_digit($id) ? (int) $id : null;
    }

    private static function secret(): string
    {
        return hash('sha256', 'route-key|'.config('app.key'), true);
    }
}
