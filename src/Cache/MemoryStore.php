<?php

declare(strict_types=1);

namespace Furni\Cache;

use Countable;
use InvalidArgumentException;

/**
 * The default store: process memory, least-recently-used eviction, bounded by entry count. It dies
 * with the process (with PHP-FPM, with the web request): use {@see Cache::files()} or
 * {@see Cache::psr16()} to keep representations across requests.
 */
final class MemoryStore implements CacheStore, Countable
{
    public const DEFAULT_MAX_ENTRIES = 1000;

    /** @var array<string, CachedResponse> least recently used first */
    private array $entries = [];

    public function __construct(private readonly int $maxEntries = self::DEFAULT_MAX_ENTRIES)
    {
        if ($maxEntries < 1) {
            throw new InvalidArgumentException('A memory cache holds at least one entry; use Cache::none() for no cache.');
        }
    }

    public function get(string $key): ?CachedResponse
    {
        $entry = $this->entries[$key] ?? null;
        if ($entry !== null) {
            unset($this->entries[$key]);
            $this->entries[$key] = $entry; // now the most recently used
        }

        return $entry;
    }

    public function put(string $key, CachedResponse $entry, int $ttlSeconds): void
    {
        unset($this->entries[$key]);
        $this->entries[$key] = $entry;
        while (count($this->entries) > $this->maxEntries && ($oldest = array_key_first($this->entries)) !== null) {
            unset($this->entries[$oldest]);
        }
    }

    public function delete(string $key): void
    {
        unset($this->entries[$key]);
    }

    public function count(): int
    {
        return count($this->entries);
    }
}
