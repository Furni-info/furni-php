<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Cache;

use DateInterval;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;
use RuntimeException;

/**
 * A minimal PSR-16 cache for tests; `failing` makes every call throw a PSR-16 exception.
 * Parameters are untyped so the class satisfies psr/simple-cache 1, 2 and 3 alike.
 */
final class ArrayPsr16 implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $values = [];

    /** @var array<string, int|null> */
    public array $ttls = [];

    public bool $failing = false;

    /**
     * @param string $key
     * @param mixed  $default
     */
    public function get($key, $default = null): mixed
    {
        $this->fail();

        return $this->values[$key] ?? $default;
    }

    /**
     * @param string                $key
     * @param mixed                 $value
     * @param int|DateInterval|null $ttl
     */
    public function set($key, $value, $ttl = null): bool
    {
        $this->fail();
        $this->values[$key] = $value;
        $this->ttls[$key] = $ttl instanceof DateInterval ? null : $ttl;

        return true;
    }

    /** @param string $key */
    public function delete($key): bool
    {
        $this->fail();
        unset($this->values[$key], $this->ttls[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->values = [];

        return true;
    }

    /**
     * @param iterable<string> $keys
     * @param mixed            $default
     *
     * @return iterable<string, mixed>
     */
    public function getMultiple($keys, $default = null): iterable
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->get($key, $default);
        }

        return $out;
    }

    /**
     * @param iterable<string, mixed> $values
     * @param int|DateInterval|null   $ttl
     */
    public function setMultiple($values, $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    /** @param iterable<string> $keys */
    public function deleteMultiple($keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    /** @param string $key */
    public function has($key): bool
    {
        return isset($this->values[$key]);
    }

    private function fail(): void
    {
        if ($this->failing) {
            throw new class ('store down') extends RuntimeException implements InvalidArgumentException {};
        }
    }
}
