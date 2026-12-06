<?php

declare(strict_types=1);

namespace Furni\Cache;

use Furni\Exceptions\ConfigurationException;
use InvalidArgumentException;

/**
 * A zero-dependency persistent store: one JSON file per entry in a directory you own, written
 * atomically (to a temporary file in the same directory, then renamed over the entry), so a
 * concurrent reader sees the old entry or the new one, never half of one. Aimed at shared hosting
 * without Redis or Memcached.
 *
 * Entries past their retention are removed when next read; nothing else prunes the directory.
 * Unreadable or malformed files read as misses and are removed. Files hold public Furni.info data
 * and no credentials.
 */
final class FileStore implements CacheStore
{
    private readonly string $directory;

    public function __construct(string $directory)
    {
        $directory = rtrim($directory, '/\\');
        if ($directory === '') {
            throw new ConfigurationException('The file cache needs a directory.');
        }
        if (! is_dir($directory)) {
            self::quietly(static fn(): bool => mkdir($directory, 0775, true));
        }
        if (! is_dir($directory)) {
            throw new ConfigurationException(sprintf('The file cache directory "%s" does not exist and could not be created.', $directory));
        }
        if (! is_writable($directory)) {
            throw new ConfigurationException(sprintf('The file cache directory "%s" is not writable.', $directory));
        }
        $this->directory = $directory;
    }

    public function get(string $key): ?CachedResponse
    {
        $path = $this->path($key);
        if (! is_file($path)) {
            return null;
        }
        $json = self::quietly(static fn(): string|false => file_get_contents($path));
        $entry = is_string($json) ? CachedResponse::fromJson($json) : null;
        if ($entry === null) {
            $this->delete($key);
        }

        return $entry;
    }

    public function put(string $key, CachedResponse $entry, int $ttlSeconds): void
    {
        $path = $this->path($key);
        $temporary = $this->directory.DIRECTORY_SEPARATOR.$key.'.'.bin2hex(random_bytes(6)).'.tmp';
        $written = self::quietly(static fn(): int|false => file_put_contents($temporary, $entry->toJson()));
        if ($written === false || ! self::quietly(static fn(): bool => rename($temporary, $path))) {
            self::quietly(static fn(): bool => ! is_file($temporary) || unlink($temporary));
        }
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        self::quietly(static fn(): bool => ! is_file($path) || unlink($path));
    }

    private function path(string $key): string
    {
        if (preg_match('/^[A-Za-z0-9_]{1,128}$/', $key) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid cache key.', $key));
        }

        return $this->directory.DIRECTORY_SEPARATOR.$key.'.json';
    }

    /**
     * Filesystem functions warn on failure; a cache failure is not the caller's problem.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private static function quietly(callable $operation): mixed
    {
        set_error_handler(static fn(): bool => true);
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
