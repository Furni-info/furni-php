<?php

declare(strict_types=1);

namespace Furni\Http;

/**
 * A URL's origin (RFC 6454: scheme, host, port; default ports made explicit, host lower-cased), so
 * credentials can be held to the configured API origin.
 *
 * @internal
 */
final class Origin
{
    /** `scheme://host:port`, or null when the URL has no scheme or host. */
    public static function of(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower($parts['scheme']) : null;
        $host = is_array($parts) && isset($parts['host']) ? strtolower($parts['host']) : null;
        if ($scheme === null || $host === null || $host === '') {
            return null;
        }
        $port = $parts['port'] ?? match ($scheme) {
            'https' => 443,
            'http' => 80,
            default => null,
        };

        return $port === null ? "{$scheme}://{$host}" : "{$scheme}://{$host}:{$port}";
    }

    /** Whether `$url` is on the same origin as `$base` (both absolute). */
    public static function same(string $url, string $base): bool
    {
        $origin = self::of($url);

        return $origin !== null && $origin === self::of($base);
    }
}
