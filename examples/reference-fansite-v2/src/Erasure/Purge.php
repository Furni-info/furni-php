<?php

declare(strict_types=1);

namespace FurniClubV2\Erasure;

use Furni\Cache\CachedResponse;
use InvalidArgumentException;

/**
 * Deletes what this site keeps about one erased Habbo: every cached API answer whose address or body
 * names them (their own pages, a lookup by name, a friend list or a room that mentions them), and every
 * log line that does. It touches only the directories and files it was given, built from the site's own
 * configuration: never a path from a notice. Deleting what is already gone is fine.
 */
final class Purge
{
    /** @param list<string> $logPatterns glob patterns of log files whose lines may name a Habbo */
    public function __construct(private readonly string $cacheDir, private readonly array $logPatterns = []) {}

    /** The id is used as a search needle, so a short or odd one would match far too much: it is refused. */
    public static function assertUsableId(string $habboId): void
    {
        if (preg_match('~^[A-Za-z0-9]+-[A-Za-z0-9_\\-]{6,100}$~', $habboId) !== 1) {
            throw new InvalidArgumentException('An erased Habbo’s id is a hotel prefix, a dash and at least six characters.');
        }
    }

    /** @return array{cache: int, log: int} how many cache entries and log lines were removed */
    public function forId(string $habboId): array
    {
        self::assertUsableId($habboId);
        $cache = 0;
        foreach (glob($this->cacheDir.'/furni_*') ?: [] as $file) {
            $json = is_file($file) ? (string) file_get_contents($file) : '';
            $entry = CachedResponse::fromJson($json);
            $names = $entry === null
                ? str_contains($json, $habboId)   // an entry the SDK can't read any more: judged by its raw text
                : str_contains($entry->url, $habboId) || str_contains($entry->body, $habboId);
            if ($names && @unlink($file)) {
                ++$cache;
            }
        }

        return ['cache' => $cache, 'log' => $this->scrubLogs(static fn(string $line): bool => str_contains($line, $habboId))];
    }

    /**
     * After a gap in the notices: any cached answer about people may be one that should be gone, so all
     * of them go (the cache refills from the API, which no longer serves an erased Habbo).
     *
     * @return int how many cache entries were removed
     */
    public function clearPeople(): int
    {
        $removed = 0;
        foreach (glob($this->cacheDir.'/furni_*') ?: [] as $file) {
            $entry = CachedResponse::fromJson(is_file($file) ? (string) file_get_contents($file) : '');
            if (($entry === null || preg_match('~/(?:users|groups|rooms|achievements|activity)(?:/|\\?|$)~', $entry->url) === 1) && @unlink($file)) {
                ++$removed;
            }
        }

        return $removed;
    }

    /** @param callable(string): bool $drop */
    private function scrubLogs(callable $drop): int
    {
        $removed = 0;
        foreach ($this->logPatterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                if (! is_file($file)) {
                    continue;
                }
                $kept = [];
                $before = $removed;
                foreach (preg_split('~(?<=\\n)~', (string) file_get_contents($file), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
                    if ($drop($line)) {
                        ++$removed;
                    } else {
                        $kept[] = $line;
                    }
                }
                if ($removed > $before) {
                    $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
                    file_put_contents($temporary, implode('', $kept));
                    rename($temporary, $file);
                }
            }
        }

        return $removed;
    }
}
