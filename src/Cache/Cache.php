<?php

declare(strict_types=1);

namespace Furni\Cache;

use Psr\SimpleCache\CacheInterface;

/**
 * Cache modes and stores.
 *
 * ```php
 * $client = Furni::client($key, cache: Cache::files(__DIR__.'/storage/furni'));   // persistent
 * $client = Furni::client($key, cache: $psr16);                                    // any PSR-16 cache
 *
 * $client->withCache(Cache::revalidate())->...   // always ask the server (If-None-Match; a 304 is charged)
 * $client->withCache(Cache::bypass())->...       // neither read nor write the cache
 * ```
 *
 * The client behaves as a private HTTP cache: it honours the server's `Cache-Control: max-age`
 * (a fresh hit makes no request and costs nothing) and revalidates stale representations with
 * their ETag. It never stores `no-store` or `private` responses, errors, or `/meta/quota`.
 */
final class Cache
{
    private function __construct() {}

    /** Serve fresh representations locally, revalidate stale ones (the default). */
    public static function default(): CacheMode
    {
        return CacheMode::Default;
    }

    /** Always ask the server; a stored ETag is still sent, and a 304 still reuses the stored body. */
    public static function revalidate(): CacheMode
    {
        return CacheMode::Revalidate;
    }

    /** Neither read nor write the cache. */
    public static function bypass(): CacheMode
    {
        return CacheMode::Bypass;
    }

    /** Process memory, least-recently-used, bounded (the default store). */
    public static function memory(int $maxEntries = MemoryStore::DEFAULT_MAX_ENTRIES): MemoryStore
    {
        return new MemoryStore($maxEntries);
    }

    /** One JSON file per entry in a directory, written atomically. */
    public static function files(string $directory): FileStore
    {
        return new FileStore($directory);
    }

    public static function psr16(CacheInterface $cache): Psr16Store
    {
        return new Psr16Store($cache);
    }

    /** No cache. */
    public static function none(): NullStore
    {
        return new NullStore();
    }
}
