<?php

declare(strict_types=1);

namespace Furni\Cache;

use Psr\SimpleCache\CacheException;
use Psr\SimpleCache\CacheInterface;

/**
 * Any PSR-16 cache (Laravel's `Cache::store()`, Symfony's `Psr16Cache`, …). Entries are stored as
 * JSON strings under keys of the form `furni_<sha256>`, valid in every PSR-16 implementation.
 *
 * Entries hold public Furni.info data and no credentials, so a cache shared between applications
 * is safe (see {@see CacheKey}). Store failures are treated as misses.
 */
final class Psr16Store implements CacheStore
{
    public function __construct(private readonly CacheInterface $cache) {}

    public function get(string $key): ?CachedResponse
    {
        try {
            $value = $this->cache->get($key);
        } catch (CacheException) {
            return null;
        }

        return is_string($value) ? CachedResponse::fromJson($value) : null;
    }

    public function put(string $key, CachedResponse $entry, int $ttlSeconds): void
    {
        try {
            $this->cache->set($key, $entry->toJson(), max(1, $ttlSeconds));
        } catch (CacheException) {
            // A cache is an optimization: a failing store never fails the request.
        }
    }

    public function delete(string $key): void
    {
        try {
            $this->cache->delete($key);
        } catch (CacheException) {
        }
    }
}
