<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Cache;

use Furni\Cache\CacheControl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CacheControlTest extends TestCase
{
    public function test_the_furni_classes_parse(): void
    {
        $batch = CacheControl::parse('public, max-age=900, s-maxage=3600');
        self::assertSame(900, $batch->maxAge(), 's-maxage is for shared caches; the SDK is private');
        self::assertFalse($batch->noStore());
        self::assertFalse($batch->isPrivate());

        $quota = CacheControl::parse('private, no-store');
        self::assertTrue($quota->noStore());
        self::assertTrue($quota->isPrivate());
        self::assertNull($quota->maxAge());
    }

    public function test_directive_names_are_case_insensitive_and_order_free(): void
    {
        $control = CacheControl::parse('S-MAXAGE=10 ,  Max-Age=5,PUBLIC');

        self::assertSame(5, $control->maxAge());
        self::assertTrue($control->has('public'));
    }

    public function test_quoted_values_and_unknown_directives(): void
    {
        $control = CacheControl::parse('max-age="60", stale-if-error=30, community="x"');

        self::assertSame(60, $control->maxAge());
        self::assertTrue($control->has('stale-if-error'), 'kept, but not acted on');
    }

    public function test_the_first_of_duplicated_directives_counts(): void
    {
        self::assertSame(10, CacheControl::parse('max-age=10, max-age=99')->maxAge());
    }

    /** @return iterable<string, array{string|null}> */
    public static function malformedMaxAge(): iterable
    {
        yield 'absent header' => [null];
        yield 'empty' => [''];
        yield 'no value' => ['max-age'];
        yield 'negative' => ['max-age=-5'];
        yield 'fraction' => ['max-age=1.5'];
        yield 'text' => ['max-age=soon'];
        yield 'overlong' => ['max-age=12345678901'];
    }

    #[DataProvider('malformedMaxAge')]
    public function test_malformed_max_age_is_no_freshness(?string $header): void
    {
        self::assertNull(CacheControl::parse($header)->maxAge());
    }

    public function test_no_cache(): void
    {
        self::assertTrue(CacheControl::parse('no-cache, max-age=60')->noCache());
    }
}
