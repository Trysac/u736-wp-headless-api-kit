<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * Opaque, signed page cursors. A cursor that was changed is refused.
 */
final class Cursor
{
    private const MAX_LENGTH = 200;

    /**
     * Encodes an offset into an opaque cursor signed with the secret.
     */
    public static function encode(int $offset, string $secret): string
    {
        $payload = (string) max(0, $offset);
        $signature = substr(hash_hmac('sha256', $payload, $secret), 0, 16);

        return rtrim(strtr(base64_encode($payload . '.' . $signature), '+/', '-_'), '=');
    }

    /**
     * Decodes a cursor to its offset.
     *
     * @throws InvalidCursorException when the cursor is too long, malformed or its signature does not match
     */
    public static function decode(string $cursor, string $secret): int
    {
        if ('' === $cursor || strlen($cursor) > self::MAX_LENGTH || 1 !== preg_match('/^[A-Za-z0-9_-]+\z/', $cursor)) {
            throw new InvalidCursorException();
        }
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        if (false === $raw || 1 !== preg_match('/^([0-9]{1,9})\.([0-9a-f]{16})\z/', $raw, $m)) {
            throw new InvalidCursorException();
        }
        $expected = substr(hash_hmac('sha256', $m[1], $secret), 0, 16);
        if (!hash_equals($expected, $m[2])) {
            throw new InvalidCursorException();
        }

        return (int) $m[1];
    }
}
