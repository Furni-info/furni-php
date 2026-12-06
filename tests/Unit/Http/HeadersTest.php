<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Http\Headers;
use Furni\Http\Request;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HeadersTest extends TestCase
{
    public function test_lookups_ignore_case_and_keep_original_spelling(): void
    {
        $headers = new Headers(['X-Request-Id' => '01ABC', 'etag' => 'W/"m-1"']);

        self::assertSame('01ABC', $headers->get('x-request-id'));
        self::assertSame('W/"m-1"', $headers->get('ETag'));
        self::assertTrue($headers->has('X-REQUEST-ID'));
        self::assertNull($headers->get('Missing'));
        self::assertSame(['X-Request-Id' => ['01ABC'], 'etag' => ['W/"m-1"']], $headers->all());
    }

    public function test_multiple_values_join_per_rfc_9110(): void
    {
        $headers = new Headers(['Vary' => ['Accept', 'Accept-Encoding']]);

        self::assertSame('Accept, Accept-Encoding', $headers->get('vary'));
        self::assertSame(['Accept', 'Accept-Encoding'], $headers->values('Vary'));
    }

    public function test_list_headers_are_compared_as_tokens(): void
    {
        // A CDN may append its own Vary token; never compare the whole string.
        $headers = new Headers(['Vary' => ['Accept', 'accept-encoding'], 'X' => 'a, ,b']);

        self::assertSame(['accept', 'accept-encoding'], $headers->tokens('Vary'));
        self::assertSame(['a', 'b'], $headers->tokens('X'));
        self::assertSame([], $headers->tokens('Missing'));
    }

    public function test_with_and_without_are_immutable(): void
    {
        $a = new Headers(['Accept' => 'text/html']);
        $b = $a->with('accept', 'application/json');
        $c = $b->without('ACCEPT');

        self::assertSame('text/html', $a->get('Accept'));
        self::assertSame('application/json', $b->get('Accept'));
        self::assertSame(1, count($b));
        self::assertFalse($c->has('Accept'));
    }

    public function test_header_injection_is_impossible(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Headers(['X-Evil' => "value\r\nX-Injected: 1"]);
    }

    public function test_invalid_names_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Headers())->with('Bad Name', 'x');
    }

    public function test_iteration_yields_name_and_values(): void
    {
        $seen = [];
        foreach (new Headers(['A' => '1', 'B' => ['2', '3']]) as $name => $values) {
            $seen[$name] = $values;
        }

        self::assertSame(['A' => ['1'], 'B' => ['2', '3']], $seen);
    }

    public function test_request_dumps_never_show_the_authorization_header(): void
    {
        $request = (new Request('GET', 'https://api.furni.info/v1/furni/throne'))->withHeader('Authorization', 'Bearer v4.local.secret');

        self::assertStringNotContainsString('v4.local.secret', print_r($request, true));
        self::assertSame('Bearer v4.local.secret', $request->headers->get('Authorization'));
    }
}
