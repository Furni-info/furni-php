<?php

declare(strict_types=1);

namespace Furni\Cache;

/** No cache at all: every call is a network request. */
final class NullStore implements CacheStore
{
    public function get(string $key): ?CachedResponse
    {
        return null;
    }

    public function put(string $key, CachedResponse $entry, int $ttlSeconds): void {}

    public function delete(string $key): void {}
}
