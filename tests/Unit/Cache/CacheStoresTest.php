<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Cache;

use DateTimeImmutable;
use Furni\Cache\Cache;
use Furni\Cache\CachedResponse;
use Furni\Cache\FileStore;
use Furni\Cache\MemoryStore;
use Furni\Cache\NullStore;
use Furni\Cache\Psr16Store;
use Furni\Exceptions\ConfigurationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CacheStoresTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'furni-cache-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    private static function entry(string $body = '{"data":1}', string $url = 'https://api.furni.info/v1/hotels'): CachedResponse
    {
        $at = new DateTimeImmutable('2026-09-17T10:00:00.250000Z');

        return new CachedResponse(
            200,
            ['content-type' => 'application/json', 'etag' => 'W/"m-0123456789abcdef0123456789abcdef"', 'cache-control' => 'public, max-age=60', 'vary' => 'Accept', 'x-request-id' => '01JREQ'],
            $body,
            $url,
            'hotels.index',
            $at,
            $at->modify('+5 seconds'),
            $at->modify('+65 seconds'),
            $at->modify('+86465 seconds'),
            3,
        );
    }

    // ---- entries ----

    public function test_entries_round_trip_exactly(): void
    {
        $entry = self::entry("{\"data\":\"\u{00e9}\\u0000binary\x00\"}");

        self::assertEquals($entry, CachedResponse::fromJson($entry->toJson()));
    }

    /** @return iterable<string, array{string}> */
    public static function malformedEntries(): iterable
    {
        $valid = json_decode(self::entry()->toJson(), true);
        assert(is_array($valid));
        $with = static fn(array $changes): string => (string) json_encode(array_merge($valid, $changes));

        yield 'not JSON' => ['{broken'];
        yield 'a list' => ['[1,2]'];
        yield 'a newer format' => [$with(['format' => CachedResponse::FORMAT + 1])];
        yield 'the previous format (ages without response delay)' => [$with(['format' => CachedResponse::FORMAT - 1])];
        yield 'status as string' => [$with(['status' => '200'])];
        yield 'body not base64' => [$with(['body' => '***'])];
        yield 'headers not a map of strings' => [$with(['headers' => ['etag' => ['a']]])];
        yield 'a header outside the allowlist' => [$with(['headers' => ['authorization' => 'Bearer x']])];
        yield 'bad date' => [$with(['fresh_until' => 'tomorrow'])];
        yield 'missing date' => [$with(['retain_until' => null])];
        yield 'negative age' => [$with(['initial_age' => -1])];
        yield 'no url' => [$with(['url' => null])];
    }

    #[DataProvider('malformedEntries')]
    public function test_malformed_entries_read_as_absent(string $json): void
    {
        self::assertNull(CachedResponse::fromJson($json));
    }

    // ---- memory ----

    public function test_memory_store_is_bounded_least_recently_used(): void
    {
        $store = new MemoryStore(2);
        $store->put('a', self::entry('a'), 60);
        $store->put('b', self::entry('b'), 60);
        $store->get('a'); // a is now more recent than b
        $store->put('c', self::entry('c'), 60);

        self::assertCount(2, $store);
        self::assertNull($store->get('b'), 'the least recently used entry was evicted');
        self::assertSame('a', $store->get('a')?->body);
        self::assertSame('c', $store->get('c')?->body);
    }

    public function test_memory_store_default_bound_and_overwrite(): void
    {
        $store = Cache::memory();
        for ($i = 0; $i < MemoryStore::DEFAULT_MAX_ENTRIES + 5; $i++) {
            $store->put("k{$i}", self::entry((string) $i), 60);
        }
        $store->put('k1004', self::entry('new'), 60);

        self::assertCount(1000, $store);
        self::assertNull($store->get('k0'));
        self::assertSame('new', $store->get('k1004')?->body);
        $store->delete('k1004');
        self::assertNull($store->get('k1004'));
    }

    public function test_memory_store_needs_room(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MemoryStore(0);
    }

    public function test_null_store_keeps_nothing(): void
    {
        $store = new NullStore();
        $store->put('a', self::entry(), 60);

        self::assertNull($store->get('a'));
    }

    // ---- files ----

    public function test_file_store_round_trips_across_instances(): void
    {
        (new FileStore($this->directory))->put('furni_abc', self::entry(), 60);

        self::assertEquals(self::entry(), (new FileStore($this->directory))->get('furni_abc'), 'a new process reads it back');
    }

    public function test_file_store_writes_atomically_and_leaves_no_temporary_files(): void
    {
        $store = Cache::files($this->directory);
        $store->put('furni_abc', self::entry('first'), 60);
        $store->put('furni_abc', self::entry('second'), 60);

        self::assertSame(['furni_abc.json'], array_map('basename', glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: []));
        self::assertSame('second', $store->get('furni_abc')?->body);
    }

    public function test_file_store_rename_replaces_a_complete_file(): void
    {
        // A reader racing a writer sees either version: the entry path only ever holds a whole file.
        $store = new FileStore($this->directory);
        $store->put('furni_abc', self::entry(str_repeat('x', 200_000)), 60);
        $contents = (string) file_get_contents($this->directory.DIRECTORY_SEPARATOR.'furni_abc.json');

        self::assertNotNull(CachedResponse::fromJson($contents));
    }

    public function test_file_store_treats_malformed_files_as_misses_and_removes_them(): void
    {
        $store = new FileStore($this->directory);
        $path = $this->directory.DIRECTORY_SEPARATOR.'furni_abc.json';
        file_put_contents($path, '{"format":1,"status":');

        self::assertNull($store->get('furni_abc'));
        self::assertFileDoesNotExist($path);
        self::assertNull($store->get('furni_missing'));
    }

    public function test_file_store_rejects_keys_that_are_not_file_safe(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FileStore($this->directory))->get('../etc/passwd');
    }

    public function test_file_store_needs_a_usable_directory(): void
    {
        $file = $this->directory.'-file';
        file_put_contents($file, 'x');
        try {
            $this->expectException(ConfigurationException::class);
            new FileStore($file);
        } finally {
            unlink($file);
        }
    }

    public function test_file_store_delete(): void
    {
        $store = new FileStore($this->directory);
        $store->put('furni_abc', self::entry(), 60);
        $store->delete('furni_abc');
        $store->delete('furni_abc');

        self::assertNull($store->get('furni_abc'));
    }

    // ---- PSR-16 ----

    public function test_psr16_store_round_trips_as_json_with_the_ttl(): void
    {
        $psr = new ArrayPsr16();
        $store = Cache::psr16($psr);
        $store->put('furni_abc', self::entry(), 120);

        self::assertIsString($psr->values['furni_abc']);
        self::assertSame(120, $psr->ttls['furni_abc']);
        self::assertEquals(self::entry(), $store->get('furni_abc'));

        $psr->values['furni_bad'] = ['not', 'a', 'string'];
        self::assertNull($store->get('furni_bad'));

        $store->delete('furni_abc');
        self::assertNull($store->get('furni_abc'));
    }

    public function test_a_failing_psr16_cache_is_a_miss_not_an_error(): void
    {
        $psr = new ArrayPsr16();
        $psr->failing = true;
        $store = new Psr16Store($psr);

        $store->put('furni_abc', self::entry(), 60);
        $store->delete('furni_abc');
        self::assertNull($store->get('furni_abc'));
    }

    public function test_stores_are_psr16_key_safe(): void
    {
        // PSR-16 reserves {}()/\@: in keys.
        self::assertDoesNotMatchRegularExpression('#[{}()/\\\\@:]#', \Furni\Cache\CacheKey::for(new \Furni\Http\Request('GET', 'https://api.furni.info/v1/furni/a:b')));
    }
}
