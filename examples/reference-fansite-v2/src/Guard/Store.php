<?php

declare(strict_types=1);

namespace FurniClubV2\Guard;

/**
 * The guard's small state: one JSON file under a lock. No service, no database; for a demo's traffic
 * a file is enough. It holds token buckets keyed by a hash of the visitor, and the day's spend.
 */
final class Store
{
    public function __construct(private readonly string $dir) {}

    /**
     * Runs a change under the lock: it gets the state by reference (changes are saved) and returns a result.
     *
     * @template T
     * @param callable(array<string, mixed>): T $change
     * @return T
     */
    public function run(callable $change): mixed
    {
        if (! is_dir($this->dir) && ! @mkdir($this->dir, 0o775, true) && ! is_dir($this->dir)) {
            throw new \RuntimeException('The guard cannot create its folder.');
        }
        $lock = fopen($this->dir.'/state.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('The guard cannot open its lock.');
        }
        flock($lock, LOCK_EX);
        try {
            $file = $this->dir.'/state.json';
            $raw = is_file($file) ? file_get_contents($file) : false;
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            /** @var array<string, mixed> $state */
            $state = is_array($decoded) ? $decoded : [];
            $result = $change($state);
            file_put_contents($file.'.tmp', json_encode($state, JSON_UNESCAPED_SLASHES));
            rename($file.'.tmp', $file);

            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
