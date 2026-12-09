<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Exceptions;

use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\UnauthorizedException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Support\Redactor;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A server (or a proxy, or a WAF) can repeat the credential it was sent in its error text. The exception
 * an app catches and logs must not carry it: the message, the problem, the string form and a dump are
 * scrubbed; `response()` keeps exactly what was received.
 */
final class ReflectedCredentialTest extends TestCase
{
    private const FEED_TOKEN = 'ft_CANARY0123456789ABCDEFGHJK';

    /** @return iterable<string, array{string}> */
    public static function keys(): iterable
    {
        // The real shape: `sk_` and a PASETO v4.local token (base64url, so with - and _), optionally with a footer.
        yield 'a secret key' => ['sk_v4.local.CANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefghij-XYZ'];
        yield 'a key with a footer' => ['sk_v4.local.CANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefghij-XYZ.eyJraWQiOiJrXzEifQ'];
        yield 'a key with no shape the SDK knows' => ['plain-canary-key-9f8e7d6c5b4a'];
    }

    #[DataProvider('keys')]
    public function test_a_server_that_repeats_the_key_does_not_put_it_in_the_exception(string $key): void
    {
        $text = "Rejected credential: Bearer {$key} (key {$key}, url-encoded ".rawurlencode($key).', base64 '.base64_encode($key).', feed '.self::FEED_TOKEN.')';
        $transport = new MockTransport(static fn(Request $r) => MockResponse::problem(401, 'unauthorized', $text, ['hint' => "send {$key}"], ['X-Request-Id' => 'req_1']));
        $client = Furni::client($key, feedToken: self::FEED_TOKEN, transport: $transport);

        try {
            $client->furni()->item('throne')->get();
            self::fail('The 401 surfaces.');
        } catch (FurniApiException $e) {
            self::assertInstanceOf(UnauthorizedException::class, $e);
            foreach ([$key, rawurlencode($key), base64_encode($key), self::FEED_TOKEN] as $secret) {
                self::assertStringNotContainsString($secret, $e->getMessage(), 'getMessage()');
                self::assertStringNotContainsString($secret, (string) $e, '(string) $e');
                self::assertStringNotContainsString($secret, print_r($e, true), 'print_r($e)');
                self::assertStringNotContainsString($secret, (string) json_encode($e->problem()), 'the problem');
                self::assertStringNotContainsString($secret, print_r($e->response(), true), 'print_r($e->response())');
                self::assertStringNotContainsString($secret, (string) $e->problem()?->detail, 'the problem detail');
            }
            self::assertStringContainsString('[redacted]', $e->getMessage());
            self::assertStringContainsString('[request req_1]', $e->getMessage(), 'what support needs survives');
            self::assertSame('unauthorized', $e->slug());
            // The response itself is exactly what was received.
            self::assertStringContainsString($key, $e->response()->body());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function otherKeys(): iterable
    {
        yield 'a secret key' => ['sk_v4.local.OTHERCANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefghij-XYZ'];
        yield 'a secret key with a footer' => ['sk_v4.local.OTHERCANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefghij-XYZ.eyJraWQiOiJrXzIifQ'];
        yield 'a publishable key' => ['pk_v4.public.OTHERCANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefghij-XYZ'];
        yield 'a token without its prefix' => ['v4.local.OTHERCANARY-QWxhZGRpbjpvcGVuIHNlc2FtZQ_0123456789abcdefghij-XYZ'];
    }

    /** A key this client was never given (a second key of the app, one a proxy echoes) is scrubbed by its shape. */
    #[DataProvider('otherKeys')]
    public function test_a_key_this_client_was_not_given_is_scrubbed_by_its_shape(string $other): void
    {
        $transport = new MockTransport(static fn(Request $r) => MockResponse::problem(401, 'unauthorized', "The key {$other} is not valid; did you mean {$other}?"));
        try {
            Furni::client('sk_v4.local.theConfiguredKey0123456789ABCDEFGHIJKLMNOPQRST', transport: $transport)->furni()->item('throne')->get();
            self::fail('The 401 surfaces.');
        } catch (FurniApiException $e) {
            self::assertStringNotContainsString('OTHERCANARY', $e->getMessage());
            self::assertStringNotContainsString('OTHERCANARY', print_r($e, true));
            self::assertStringNotContainsString('0123456789abcdefghij', (string) $e->problem()?->detail);
            self::assertStringContainsString('[redacted]', $e->getMessage());
        }
        self::assertStringNotContainsString('OTHERCANARY', Redactor::shapeOnly()->scrub("key {$other} end"));
        self::assertSame('key [redacted] end', Redactor::shapeOnly()->scrub("key {$other} end"));
    }

    public function test_a_server_that_repeats_an_authorization_line_does_not_put_it_in_the_exception(): void
    {
        $transport = new MockTransport(static fn(Request $r) => MockResponse::problem(403, 'forbidden', "Denied.\nAuthorization: Bearer anything-at-all-here\nCookie: session=abc123"));
        try {
            Furni::client('k-canary-key-value', transport: $transport)->furni()->item('throne')->get();
            self::fail('The 403 surfaces.');
        } catch (FurniApiException $e) {
            self::assertStringNotContainsString('anything-at-all-here', $e->getMessage());
            self::assertStringNotContainsString('abc123', $e->getMessage());
            self::assertStringNotContainsString('anything-at-all-here', print_r($e, true));
        }
    }

    public function test_a_request_id_that_is_the_credential_does_not_reach_the_message(): void
    {
        $key = 'plain-canary-key-9f8e7d6c5b4a';
        $transport = new MockTransport(static fn(Request $r) => MockResponse::problem(500, 'internal-error', 'Failed.', [], ['X-Request-Id' => $key]));
        try {
            Furni::client($key, transport: $transport)->furni()->item('throne')->get();
            self::fail('The 500 surfaces.');
        } catch (FurniApiException $e) {
            self::assertStringNotContainsString($key, $e->getMessage());
            self::assertStringNotContainsString($key, (string) $e);
        }
    }

    public function test_ordinary_error_text_is_untouched(): void
    {
        $transport = new MockTransport(static fn(Request $r) => MockResponse::problem(404, 'not-found', 'No such furni: throne_x.'));
        try {
            Furni::client('sk_live_whatever1234567', transport: $transport)->furni()->item('throne_x')->get();
            self::fail('The 404 surfaces.');
        } catch (FurniApiException $e) {
            self::assertStringStartsWith('No such furni: throne_x.', $e->getMessage());
            self::assertSame('No such furni: throne_x.', $e->problem()?->detail);
        }
    }
}
