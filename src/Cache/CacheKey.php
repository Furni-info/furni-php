<?php

declare(strict_types=1);

namespace Furni\Cache;

use Furni\Http\Request;

/**
 * The identity of a stored representation:
 *
 *     sha256("furni-php:v{FORMAT}|{partition}|GET|{full canonical URL}|accept={Accept}")
 *
 * - The full URL is exactly the one sent: base URL, percent-encoded path and the canonical
 *   (sorted) query, hotel included. The same builders produce the wire request and the key.
 * - `Accept` is the only request header Furni.info varies on (`Vary: Accept`); the SDK always sends
 *   `application/json`.
 * - Keys are **not** partitioned by API key by default: keyed Furni.info data is `public` and
 *   shareable, and the only private resource (`/meta/quota`) is never stored. With
 *   `partitionCacheByKey: true` the partition is a one-way digest of the key, itself hashed into
 *   the cache key: no credential, nor anything it could be recovered from, is ever stored.
 *
 * @internal
 */
final class CacheKey
{
    public const ACCEPT = 'application/json';

    public static function for(Request $request, string $partition = '', string $accept = self::ACCEPT): string
    {
        return 'furni_'.hash('sha256', sprintf(
            'furni-php:v%d|%s|%s|%s|accept=%s',
            CachedResponse::FORMAT,
            $partition,
            strtoupper($request->method),
            $request->url,
            $accept,
        ));
    }
}
