<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Http\Deprecation;
use Furni\Http\Headers;
use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use PHPUnit\Framework\TestCase;

final class DeprecationTest extends TestCase
{
    public function test_a_response_without_the_headers_has_no_notice(): void
    {
        self::assertNull(Deprecation::fromHeaders(new Headers(['Content-Type' => 'application/json'])));
        self::assertNull((new ResponseInfo(new Response(200)))->deprecation());
    }

    public function test_the_three_headers_are_read(): void
    {
        $info = new ResponseInfo(new Response(200, new Headers([
            'Deprecation' => '@1796083200',
            'Sunset' => 'Mon, 04 Jan 2027 00:00:00 GMT',
            'Link' => '<https://docs.furni.info/changelog>; rel="deprecation"',
        ])));

        $d = $info->deprecation();
        self::assertNotNull($d);
        self::assertSame('2026-12-01T00:00:00+00:00', $d->deprecatedAt?->format('c'));
        self::assertSame('2027-01-04T00:00:00+00:00', $d->sunsetAt?->format('c'));
        self::assertSame('https://docs.furni.info/changelog', $d->link);
    }

    public function test_the_deprecation_link_is_found_among_other_links(): void
    {
        $d = Deprecation::fromHeaders(new Headers([
            'Deprecation' => '@1796083200',
            'Link' => '<https://api.furni.info/v1/x?page=2>; rel="next", <https://docs.furni.info/changes/7>; rel="deprecation"; type="text/html"',
        ]));

        self::assertSame('https://docs.furni.info/changes/7', $d?->link);
    }

    public function test_an_undated_or_odd_value_still_signals_a_deprecation(): void
    {
        $d = Deprecation::fromHeaders(new Headers(['Deprecation' => 'true', 'Sunset' => 'next spring']));

        self::assertNotNull($d);
        self::assertNull($d->deprecatedAt);
        self::assertNull($d->sunsetAt);
        self::assertNull($d->link);
    }

    public function test_a_sunset_alone_is_a_notice(): void
    {
        $d = Deprecation::fromHeaders(new Headers(['Sunset' => 'Mon, 04 Jan 2027 00:00:00 GMT']));

        self::assertSame('2027-01-04', $d?->sunsetAt?->format('Y-m-d'));
        self::assertNull($d->deprecatedAt);
    }
}
