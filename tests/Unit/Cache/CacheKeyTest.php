<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Cache;

use Furni\Cache\CacheKey;
use Furni\Execution\RequestFactory;
use Furni\Http\Request;
use Furni\Operations\Operations;
use PHPUnit\Framework\TestCase;

/**
 * One key per distinct question: base URL, path, query (and so hotel) and Accept. The same builders
 * produce the wire request and the key, so equivalent calls share one entry.
 */
final class CacheKeyTest extends TestCase
{
    /** @param array<string, mixed> $query */
    private static function key(string $operation, array $query = [], string $base = 'https://api.furni.info/v1'): string
    {
        return CacheKey::for((new RequestFactory($base))->build(Operations::get($operation), [], $query));
    }

    public function test_keys_are_store_safe_digests(): void
    {
        self::assertMatchesRegularExpression('/^furni_[0-9a-f]{64}$/', self::key('meta.coverage'));
    }

    public function test_the_same_question_has_the_same_key(): void
    {
        self::assertSame(self::key('meta.coverage', ['hotel' => 'nl']), self::key('meta.coverage', ['hotel' => 'nl']));
    }

    public function test_hotels_queries_paths_and_base_urls_are_distinct(): void
    {
        $keys = [
            self::key('meta.coverage'),
            self::key('meta.coverage', ['hotel' => 'nl']),
            self::key('meta.coverage', ['hotel' => 'de']),
            self::key('meta.coverage', ['hotel' => 'de', 'dataset' => 'shop']),
            self::key('meta.health'),
            self::key('meta.coverage', [], 'https://api.furni.example/v1'),
            self::key('meta.coverage', [], 'https://api.furni.info/v2'),
        ];

        self::assertSame($keys, array_values(array_unique($keys)));
    }

    public function test_query_order_does_not_matter(): void
    {
        $a = new Request('GET', 'https://api.furni.info/v1/meta/coverage?dataset=shop&hotel=de');
        $factory = self::key('meta.coverage', ['hotel' => 'de', 'dataset' => 'shop']);

        self::assertSame(CacheKey::for($a), $factory, 'the factory sorts the query; raw paths go through the same builder');
    }

    public function test_path_encoding_is_part_of_the_identity(): void
    {
        $encoded = new Request('GET', 'https://api.furni.info/v1/furni/rare_dragonlamp%2A3');
        $literal = new Request('GET', 'https://api.furni.info/v1/furni/rare_dragonlamp*3');

        self::assertNotSame(CacheKey::for($encoded), CacheKey::for($literal), 'the SDK only ever produces the encoded form');
    }

    public function test_accept_and_method_are_part_of_the_identity(): void
    {
        $request = new Request('GET', 'https://api.furni.info/v1/meta/health');

        self::assertNotSame(CacheKey::for($request), CacheKey::for($request, '', 'text/html'));
        self::assertNotSame(CacheKey::for($request), CacheKey::for(new Request('HEAD', $request->url)));
    }

    public function test_a_partition_separates_entries(): void
    {
        $request = new Request('GET', 'https://api.furni.info/v1/hotels');

        self::assertNotSame(CacheKey::for($request), CacheKey::for($request, 'key:abc'));
    }
}
