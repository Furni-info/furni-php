<?php

declare(strict_types=1);

namespace FurniClubV2\Erasure;

use Furni\Erasures\ErasedSubjects;
use Furni\Hotel;
use RuntimeException;

/**
 * What this site remembers so it can honour erasures: the Habbos it has been told are
 * erased (opaque ids and the day, no names and no reason), the sync cursor, and when it last ran. The
 * set is what the SDK's guard reads, so a web request never serves a cached copy of an erased Habbo.
 * A tombstone is kept on purpose: forgetting it would let the data be collected again.
 */
final class ErasureStore
{
    public function __construct(private readonly string $dir) {}

    /** Whether this Habbo is recorded as erased. A file that can't be read throws: never "not erased". */
    public function contains(Hotel $hotel, string $habboId): bool
    {
        return isset($this->erased()[self::key($hotel, $habboId)]);
    }

    /** Records an erased Habbo. @return bool true when newly recorded */
    public function add(Hotel $hotel, string $habboId): bool
    {
        return $this->locked(function () use ($hotel, $habboId): bool {
            $erased = $this->erased();
            $key = self::key($hotel, $habboId);
            if (isset($erased[$key])) {
                return false;
            }
            $erased[$key] = gmdate('Y-m-d');
            $this->write('erased.json', $erased);

            return true;
        });
    }

    public function count(): int
    {
        return count($this->erased());
    }

    public function cursor(): ?string
    {
        $text = $this->read('cursor.txt');

        return $text === null || trim($text) === '' ? null : trim($text);
    }

    public function saveCursor(string $cursor): void
    {
        $this->locked(function () use ($cursor): void {
            $this->writeText('cursor.txt', $cursor);
        });
    }

    /** Notes a run: when, how many notices it handled and how it ended. */
    public function recordRun(int $processed, string $result): void
    {
        $this->locked(function () use ($processed, $result): void {
            $this->write('status.json', ['at' => gmdate('Y-m-d\\TH:i:s\\Z'), 'processed' => $processed, 'result' => $result]);
        });
    }

    /** @return array{at: string, processed: int, result: string}|null */
    public function lastRun(): ?array
    {
        $data = json_decode($this->read('status.json') ?? '', true);

        return is_array($data) && is_string($data['at'] ?? null) && is_int($data['processed'] ?? null) && is_string($data['result'] ?? null)
            ? ['at' => $data['at'], 'processed' => $data['processed'], 'result' => $data['result']]
            : null;
    }

    /** The guard for `Furni::client(erasedSubjects:)`. */
    public function guard(): ErasedSubjects
    {
        return ErasedSubjects::fromCallable(fn(Hotel $hotel, string $habboId): bool => $this->contains($hotel, $habboId));
    }

    private static function key(Hotel $hotel, string $habboId): string
    {
        return $hotel->value.'/'.$habboId;
    }

    /** @return array<string, string> */
    private function erased(): array
    {
        $json = $this->read('erased.json');
        if ($json === null) {
            return [];
        }
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new RuntimeException('The erased-subjects file is unreadable, so no Habbo can be assumed not erased.');
        }
        $erased = [];
        foreach ($data as $key => $day) {
            if (is_string($key) && is_string($day)) {
                $erased[$key] = $day;
            }
        }

        return $erased;
    }

    private function read(string $name): ?string
    {
        $path = $this->dir.'/'.$name;

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    /** @param array<string, mixed> $data */
    private function write(string $name, array $data): void
    {
        $this->writeText($name, json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function writeText(string $name, string $text): void
    {
        $temporary = $this->dir.'/'.$name.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($temporary, $text);
        rename($temporary, $this->dir.'/'.$name);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function locked(callable $work): mixed
    {
        if (! is_dir($this->dir) && ! @mkdir($this->dir, 0700, true) && ! is_dir($this->dir)) {
            throw new RuntimeException('The erasure directory can’t be created.');
        }
        $lock = fopen($this->dir.'/.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('The erasure directory can’t be locked.');
        }
        try {
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
