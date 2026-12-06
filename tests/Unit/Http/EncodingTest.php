<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Http\PathEncoder;
use Furni\Http\QueryString;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EncodingTest extends TestCase
{
    public function test_query_keys_are_sorted_byte_wise(): void
    {
        self::assertSame(
            'hotel=nl&limit=50&q=troon&sort=-name',
            QueryString::build(['sort' => '-name', 'q' => 'troon', 'limit' => '50', 'hotel' => 'nl']),
        );
    }

    public function test_the_same_logical_query_always_produces_the_same_bytes(): void
    {
        $a = QueryString::build(['rare' => 'true', 'type' => 'floor', 'hotel' => 'nl']);
        $b = QueryString::build(['hotel' => 'nl', 'type' => 'floor', 'rare' => 'true']);

        self::assertSame($a, $b);
    }

    public function test_values_are_rfc3986_encoded_and_plus_never_means_space(): void
    {
        // The server decodes '+' as a space, so a literal plus must travel as %2B.
        self::assertSame('q=a%2Bb%20c', QueryString::build(['q' => 'a+b c']));
        self::assertSame('contains=rare_dragonlamp%2A3', QueryString::build(['contains' => 'rare_dragonlamp*3']));
        self::assertSame('q=%C3%A9%26%3D', QueryString::build(['q' => 'é&=']));
    }

    public function test_commas_stay_literal_for_readable_lists(): void
    {
        self::assertSame('include=population,presence', QueryString::build(['include' => 'population,presence']));
    }

    public function test_empty_query(): void
    {
        self::assertSame('', QueryString::build([]));
    }

    public function test_path_templates_encode_each_segment(): void
    {
        self::assertSame('/furni/rare_dragonlamp%2A3', PathEncoder::fill('/furni/{cn}', ['cn' => 'rare_dragonlamp*3']));
        self::assertSame('/furni/throne/revisions/61856', PathEncoder::fill('/furni/{cn}/revisions/{rev}', ['cn' => 'throne', 'rev' => 61856]));
        self::assertSame('/figures/hr-3871-45.hd-180-1', PathEncoder::fill('/figures/{figure}', ['figure' => 'hr-3871-45.hd-180-1']));
        self::assertSame('/furni/a%2Fb', PathEncoder::fill('/furni/{cn}', ['cn' => 'a/b']), 'a value can never add a path segment');
    }

    public function test_missing_or_empty_path_params_fail(): void
    {
        try {
            PathEncoder::fill('/furni/{cn}', []);
            self::fail('expected exception');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('cn', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        PathEncoder::fill('/furni/{cn}', ['cn' => '']);
    }

    public function test_raw_paths_normalize_idempotently(): void
    {
        self::assertSame('/furni/rare_dragonlamp%2A3', PathEncoder::normalize('/furni/rare_dragonlamp*3'));
        self::assertSame('/furni/rare_dragonlamp%2A3', PathEncoder::normalize('/furni/rare_dragonlamp%2A3'));
        self::assertSame('/meta/health', PathEncoder::normalize('/meta/health'));
    }
}
