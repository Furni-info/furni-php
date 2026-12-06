<?php

declare(strict_types=1);

namespace Furni\Http;

/**
 * Canonical query-string encoding. It is used for the wire, for cache keys and for cursor replay,
 * so the same logical query always produces the same bytes.
 *
 * - keys are sorted (byte order), matching the server's request identity;
 * - keys and values are percent-encoded per RFC 3986 (`rawurlencode`), so a literal `+` travels as
 *   `%2B`: the server decodes `+` as a space;
 * - commas stay literal (they are legal in a query and keep comma lists readable in logs).
 *
 * @internal
 */
final class QueryString
{
    /**
     * @param array<string, string> $pairs already-serialized values
     */
    public static function build(array $pairs): string
    {
        if ($pairs === []) {
            return '';
        }
        ksort($pairs, SORT_STRING);

        $parts = [];
        foreach ($pairs as $key => $value) {
            $parts[] = self::encode($key).'='.self::encode($value);
        }

        return implode('&', $parts);
    }

    private static function encode(string $value): string
    {
        return str_replace('%2C', ',', rawurlencode($value));
    }
}
