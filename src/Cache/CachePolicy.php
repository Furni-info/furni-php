<?php

declare(strict_types=1);

namespace Furni\Cache;

use DateTimeImmutable;
use DateTimeZone;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\RateLimit\RetryAfter;

/**
 * What may be stored, for how long, and what may be reused (RFC 9111, private cache).
 *
 * - Only `GET` 200 `application/json` responses are stored; never problems or other statuses.
 * - Never `no-store` or `private` responses, and never `/meta/quota` (the one private resource),
 *   whatever it says.
 * - Freshness comes only from `max-age`. No heuristic freshness: a response without `max-age` is
 *   stored only when it has an ETag, stale from the start, so it can be revalidated. `no-cache`
 *   means the same: store, but always revalidate.
 * - Age follows RFC 9111 section 4.2.3 exactly, for fetched responses and 304s alike (see {@see initialAge()}).
 * - `Vary` may only name headers the key covers: `Accept` (in the key) and `Accept-Encoding`
 *   (transfer compression is undone before storing, so every coding yields the same stored body).
 *   Anything else, `*` included, is neither stored nor reused.
 * - Stale entries are retained for a window after `max-age`, so their ETag can still earn a 304.
 *
 * @internal
 */
final class CachePolicy
{
    public const DEFAULT_RETENTION = 86400;

    /** Operations that are never read from or written to the cache. */
    private const NEVER_CACHED = ['meta.quota'];

    private const SUPPORTED_VARY = ['accept', 'accept-encoding'];

    public static function mayUseCache(Request $request): bool
    {
        return strtoupper($request->method) === 'GET'
            && ! in_array($request->operation, self::NEVER_CACHED, true)
            && ! str_ends_with((string) parse_url($request->url, PHP_URL_PATH), '/meta/quota');
    }

    public static function isStorable(Response $response): bool
    {
        if ($response->status !== 200 || $response->mediaType() !== 'application/json') {
            return false;
        }
        $control = CacheControl::parse($response->headers->get('Cache-Control'));
        if ($control->noStore() || $control->isPrivate() || ! self::varyIsSupported($response->headers)) {
            return false;
        }

        return $control->maxAge() !== null || self::etag($response->headers) !== null;
    }

    public static function varyIsSupported(Headers $headers): bool
    {
        foreach ($headers->tokens('Vary') as $token) {
            if (! in_array($token, self::SUPPORTED_VARY, true)) {
                return false; // includes "*"
            }
        }

        return true;
    }

    /** Whether a stored entry may still be reused (its stored `Vary` may predate a policy change). */
    public static function isReusable(CachedResponse $entry, Request $request, DateTimeImmutable $now): bool
    {
        return $entry->url === $request->url
            && $entry->isRetained($now)
            && self::varyIsSupported(new Headers(isset($entry->headers['vary']) ? ['Vary' => $entry->headers['vary']] : []));
    }

    /**
     * The entry for a response the server has just sent or confirmed.
     *
     * @param Headers           $headers      the representation's headers after any 304 merge (so the
     *                                        304's own `Age` and `Date` when it is a revalidation)
     * @param DateTimeImmutable $requestTime  when the attempt that produced the response was sent
     * @param DateTimeImmutable $responseTime when that response was received
     */
    public static function entry(
        Request $request,
        int $status,
        Headers $headers,
        string $body,
        DateTimeImmutable $requestTime,
        DateTimeImmutable $responseTime,
        int $retention,
        ?DateTimeImmutable $storedAt = null,
    ): CachedResponse {
        $control = CacheControl::parse($headers->get('Cache-Control'));
        $lifetime = $control->noCache() ? 0 : ($control->maxAge() ?? 0);
        $initialAge = self::initialAge($headers, $requestTime, $responseTime);
        // Fresh while current_age = initialAge + (now - responseTime) < lifetime.
        $freshUntil = self::at(self::seconds($responseTime) + $lifetime - $initialAge);
        $retainUntil = self::at(max(self::seconds($freshUntil), self::seconds($responseTime)) + max(0, $retention));

        $stored = [];
        foreach (CachedResponse::STORED_HEADERS as $name) {
            $value = $headers->get($name);
            if ($value !== null) {
                $stored[$name] = $value;
            }
        }

        return new CachedResponse($status, $stored, $body, $request->url, $request->operation, $storedAt ?? $responseTime, $responseTime, $freshUntil, $retainUntil, $initialAge);
    }

    /**
     * RFC 9111 section 4.2.3 `corrected_initial_age`, in seconds:
     *
     *     apparent_age          = max(0, response_time - date_value)
     *     response_delay        = response_time - request_time
     *     corrected_age_value   = age_value + response_delay
     *     corrected_initial_age = max(apparent_age, corrected_age_value)
     *
     * - `request_time` and `response_time` are those of the attempt that produced the response
     *   (retry waits and earlier attempts are not response delay).
     * - `Date` is used deliberately, as the RFC says. Clock skew can only make the result more
     *   conservative: a server clock ahead of the SDK's yields no apparent age (never negative),
     *   and one behind it can only shorten freshness, costing a revalidation, never serving an
     *   expired representation. An absent or malformed `Date` contributes no apparent age.
     */
    public static function initialAge(Headers $headers, DateTimeImmutable $requestTime, DateTimeImmutable $responseTime): float
    {
        $responseAt = self::seconds($responseTime);
        $date = self::date($headers);
        $apparent = $date === null ? 0.0 : max(0.0, $responseAt - self::seconds($date));
        $delay = max(0.0, $responseAt - self::seconds($requestTime));

        return max($apparent, self::age($headers) + $delay);
    }

    /** @internal seconds since the epoch, with microseconds */
    public static function seconds(DateTimeImmutable $at): float
    {
        return (float) $at->format('U.u');
    }

    private static function at(float $seconds): DateTimeImmutable
    {
        $at = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $seconds), new DateTimeZone('UTC'));

        return ($at === false ? new DateTimeImmutable('@'.(int) floor($seconds)) : $at)->setTimezone(new DateTimeZone('UTC'));
    }

    /** The `Date` header (an IMF-fixdate), or null when absent or malformed. */
    private static function date(Headers $headers): ?DateTimeImmutable
    {
        $value = trim((string) $headers->get('Date'));
        $date = $value === '' ? false : DateTimeImmutable::createFromFormat('!'.RetryAfter::HTTP_DATE, $value, new DateTimeZone('UTC'));

        return $date === false || $date->format(RetryAfter::HTTP_DATE) !== $value ? null : $date;
    }

    /** How long a store may keep an entry, in whole seconds (at least 1). */
    public static function ttl(CachedResponse $entry, DateTimeImmutable $now): int
    {
        return max(1, $entry->retainUntil->getTimestamp() - $now->getTimestamp());
    }

    public static function etag(Headers $headers): ?string
    {
        $etag = $headers->get('ETag');

        return $etag === null || trim($etag) === '' ? null : trim($etag);
    }

    /**
     * RFC 9110 section 8.8.3.2 weak comparison: equal once any `W/` prefix is ignored. Validators are
     * otherwise opaque: never parsed, reconstructed or compared in any other way.
     */
    public static function weakMatch(string $a, string $b): bool
    {
        $strip = static fn(string $tag): string => str_starts_with($tag, 'W/') ? substr($tag, 2) : $tag;

        return $strip(trim($a)) === $strip(trim($b));
    }

    /** `Age` in seconds; absent or malformed counts as 0. */
    public static function age(Headers $headers): int
    {
        $age = trim((string) $headers->get('Age'));

        return preg_match('/^\d{1,10}$/', $age) === 1 ? (int) $age : 0;
    }
}
