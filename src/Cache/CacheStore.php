<?php

declare(strict_types=1);

namespace Furni\Cache;

/**
 * Where the client keeps stored representations. Choose one with `Furni::client(cache: ...)`:
 * {@see Cache::memory()} (the default), {@see Cache::files()}, {@see Cache::psr16()} or
 * {@see Cache::none()}.
 *
 * A store is a plain key-value space: freshness, validation and what may be stored are the SDK's call:
 * it never defers to the store. Stores treat unreadable entries as absent, and a failing store never
 * fails the request (a cache is an optimization).
 */
interface CacheStore
{
    public function get(string $key): ?CachedResponse;

    /**
     * @param int $ttlSeconds how long the store may keep the entry (freshness plus retention); a
     *                        store may drop it earlier
     */
    public function put(string $key, CachedResponse $entry, int $ttlSeconds): void;

    public function delete(string $key): void;
}
