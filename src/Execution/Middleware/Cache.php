<?php

declare(strict_types=1);

namespace Furni\Execution\Middleware;

use DateTimeImmutable;
use Furni\Cache\CacheControl;
use Furni\Cache\CachedResponse;
use Furni\Cache\CacheInfo;
use Furni\Cache\CacheKey;
use Furni\Cache\CacheMode;
use Furni\Cache\CachePolicy;
use Furni\Cache\CacheStatus;
use Furni\Cache\CacheStore;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\Middleware;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use Furni\Support\Clock;

/**
 * The private HTTP representation cache, outermost in the pipeline so a fresh hit
 * touches nothing below it: no retry loop, no rate-limit tracking, no authentication, no transport.
 *
 * | Stored entry        | `Default` mode                          | `Revalidate` mode         | `Bypass` |
 * |---------------------|-----------------------------------------|---------------------------|----------|
 * | none                | fetch, store if cacheable (`Miss`)      | same                      | fetch, no read, no write (`Bypass`) |
 * | fresh               | serve it: no request (`Hit`)            | conditional request       | 〃       |
 * | stale, with ETag    | conditional request (`If-None-Match`)   | conditional request       | 〃       |
 * | stale, no ETag      | unconditional fetch                     | unconditional fetch       | 〃       |
 *
 * A conditional request's answer:
 * - **304**: the stored body is reused; the 304's headers (its own request id, cost and rate
 *   headers, new `Cache-Control`, a new ETag) are merged over the stored ones; freshness restarts
 *   (`Revalidated`). The 304 is a real, charged request and is accounted as one.
 * - **200**: the new representation replaces the entry (`Refreshed`).
 * - **404 / 410**: the entry is dropped. Other errors keep it (there is no stale-on-error serving;
 *   the error is raised).
 * - A 304 the SDK cannot pair with a stored representation is an {@see UnexpectedResponseException}
 *   and nothing is stored: when it sent no validator (there is no body to reuse), or when the 304
 *   names a different ETag than the one sent (the stored entry is then dropped as well).
 *
 * A hit carries no attempts and no cost: stored entries never contain rate-limit headers, and they
 * never pass through rate-limit tracking, so historical budget figures never reach live state.
 * Keyed operations still require a configured API key before anything is served from the cache.
 *
 * @internal
 */
final class Cache implements Middleware
{
    public function __construct(
        private readonly CacheStore $store,
        private readonly Clock $clock,
        private readonly bool $hasApiKey,
        private readonly string $partition = '',
        private readonly int $retention = CachePolicy::DEFAULT_RETENTION,
        /** The opt-in erasure guard: never serve a cached copy of an erased Habbo's `/users/{id}` resources. */
        private readonly ?\Furni\Erasures\ErasedSubjects $erased = null,
    ) {}

    /** Whether the URL is one of an erased Habbo's resources (`/hotels/{hotel}/users/{id}…`). */
    private static function namesErased(string $url, \Furni\Erasures\ErasedSubjects $erased): bool
    {
        if (preg_match('#/hotels/([a-z]+)/users/([^/?\#]+)#', (string) parse_url($url, PHP_URL_PATH), $m) !== 1) {
            return false;
        }
        $hotel = \Furni\Hotel::tryFrom($m[1]);
        $id = rawurldecode($m[2]);

        return $hotel !== null && ! in_array($id, ['search', 'resolve'], true) && $erased->contains($hotel, $id);
    }

    public function process(Request $request, callable $next): Response
    {
        if ($request->requiresKey && ! $this->hasApiKey) {
            throw MissingApiKeyException::forOperation($request->operation ?? $request->url);
        }
        $mode = $request->cacheMode ?? CacheMode::Default;

        if (! CachePolicy::mayUseCache($request)) {
            return $this->unpaired($next($request), $request)->withCache(new CacheInfo(CacheStatus::NotCacheable));
        }
        if ($mode === CacheMode::Bypass) {
            return $this->unpaired($next($request), $request)->withCache(new CacheInfo(CacheStatus::Bypass));
        }

        $key = CacheKey::for($request, $this->partition);
        $now = $this->clock->now();
        $entry = $this->store->get($key);
        if ($entry !== null && $this->erased !== null && self::namesErased($request->url, $this->erased)) {
            $this->store->delete($key);                 // the server answers 404 for it now; never our old copy
            $entry = null;
        }
        if ($entry !== null && ! CachePolicy::isReusable($entry, $request, $now)) {
            $this->store->delete($key);
            $entry = null;
        }

        if ($entry !== null && $mode === CacheMode::Default && $entry->isFresh($now)) {
            return $this->hit($entry, $request, $now);
        }

        $etag = $entry?->etag();
        $response = $next($etag === null ? $request : $request->withHeader('If-None-Match', $etag));
        $now = $this->clock->now();

        if ($response->status === 304) {
            if ($entry === null || $etag === null) {
                return $this->unpaired($response, $request);
            }

            return $this->revalidated($key, $entry, $etag, $request, $response, $now);
        }
        if ($response->status >= 200 && $response->status < 300) {
            return $this->fetched($key, $entry, $request, $response, $now);
        }
        if ($entry !== null && ($response->status === 404 || $response->status === 410)) {
            $this->store->delete($key);
        }

        return $response->withCache(new CacheInfo(CacheStatus::NotCacheable));
    }

    private function hit(CachedResponse $entry, Request $request, DateTimeImmutable $now): Response
    {
        $headers = new Headers([...$entry->headers, 'age' => (string) $entry->ageSeconds($now)]);

        return new Response(
            $entry->status,
            $headers,
            $entry->body,
            $request->forRecord(),
            0.0,
            $entry->validatedAt,
            [], // no attempt was made
            CacheInfo::forEntry(CacheStatus::Hit, $entry, $now),
        );
    }

    private function revalidated(string $key, CachedResponse $entry, string $etag, Request $request, Response $notModified, DateTimeImmutable $now): Response
    {
        $newEtag = CachePolicy::etag($notModified->headers);
        if ($newEtag !== null && ! CachePolicy::weakMatch($newEtag, $etag)) {
            $this->store->delete($key);

            throw new UnexpectedResponseException(sprintf(
                'Furni.info answered 304 Not Modified for %s with ETag %s, but the stored representation has %s; '
                .'the stored copy was discarded. Retry the call to fetch the current representation.',
                $request->url,
                $newEtag,
                $etag,
            ), new ResponseInfo($notModified));
        }

        // RFC 9111 section 4.3.4: the 304's headers update the stored ones; the body is the stored one.
        $headers = new Headers($entry->headers);
        foreach ($notModified->headers as $name => $values) {
            if (! in_array(strtolower($name), ['content-type', 'content-length', 'content-encoding', 'transfer-encoding'], true)) {
                $headers = $headers->without($name);
                foreach ($values as $value) {
                    $headers = self::add($headers, $name, $value);
                }
            }
        }
        $merged = new Response($entry->status, $headers, $entry->body, $notModified->request, $notModified->durationMs, $notModified->receivedAt, $notModified->attemptLog, null, $notModified->sentAt, timings: $notModified->timings);

        $control = CacheControl::parse($headers->get('Cache-Control'));
        if ($control->noStore() || $control->isPrivate() || ! CachePolicy::varyIsSupported($headers)) {
            $this->store->delete($key);

            return $merged->withCache(new CacheInfo(CacheStatus::Revalidated, $entry->storedAt, $now));
        }
        $refreshed = CachePolicy::entry($request, $entry->status, $headers, $entry->body, $notModified->sentAt ?? $now, $notModified->receivedAt ?? $now, $this->retention, $entry->storedAt);
        $this->store->put($key, $refreshed, CachePolicy::ttl($refreshed, $now));

        return $merged->withCache(CacheInfo::forEntry(CacheStatus::Revalidated, $refreshed, $now));
    }

    private function fetched(string $key, ?CachedResponse $previous, Request $request, Response $response, DateTimeImmutable $now): Response
    {
        if (! CachePolicy::isStorable($response)) {
            if ($previous !== null) {
                $this->store->delete($key);
            }

            return $response->withCache(new CacheInfo(CacheStatus::NotCacheable));
        }
        $entry = CachePolicy::entry($request, $response->status, $response->headers, $response->body, $response->sentAt ?? $now, $response->receivedAt ?? $now, $this->retention);
        $this->store->put($key, $entry, CachePolicy::ttl($entry, $now));

        return $response->withCache(CacheInfo::forEntry($previous === null ? CacheStatus::Miss : CacheStatus::Refreshed, $entry, $now));
    }

    /**
     * A 304 with no stored representation to pair it with cannot be turned into a result, unless the
     * caller sent the validator itself (a render fetch with `ifNoneMatch`): that 304 is theirs to read.
     */
    private function unpaired(Response $response, Request $request): Response
    {
        if ($response->status !== 304 || $request->headers->has('If-None-Match')) {
            return $response;
        }

        throw new UnexpectedResponseException(
            'Furni.info answered 304 Not Modified, but the SDK holds no stored representation for this request '
            .'(it sent no validator), so there is no body to return. Nothing was cached.',
            new ResponseInfo($response),
        );
    }

    private static function add(Headers $headers, string $name, string $value): Headers
    {
        $existing = $headers->values($name);

        return $existing === []
            ? $headers->with($name, $value)
            : new Headers([...$headers->all(), $name => [...$existing, $value]]);
    }
}
