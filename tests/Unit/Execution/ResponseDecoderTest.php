<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\ResponseDecoder;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

final class ResponseDecoderTest extends TestCase
{
    public function test_success_envelope(): void
    {
        $response = MockResponse::json(200, Fixtures::json('envelopes/furni.show.throne.nl.json'), ['ETag' => 'W/"m-0123456789abcdef0123456789abcdef"'])
            ->withRequest(new Request('GET', 'https://api.furni.info/v1/furni/throne?hotel=nl', operation: 'furni.show'));

        $envelope = ResponseDecoder::envelope($response);

        self::assertIsArray($envelope->data);
        self::assertSame('throne', $envelope->data['classname']);
        self::assertSame('available', $envelope->meta->availability->state->value);
        self::assertSame(MockResponse::REQUEST_ID, $envelope->response->requestId());
        self::assertSame('W/"m-0123456789abcdef0123456789abcdef"', $envelope->response->etag(), 'validators are kept verbatim');
        self::assertSame('furni.show', $envelope->response->operation());
    }

    public function test_data_is_kept_exactly_including_null_and_empty(): void
    {
        self::assertSame([], ResponseDecoder::envelope(MockResponse::envelope([]))->data);
        self::assertNull(ResponseDecoder::envelope(MockResponse::envelope(null))->data);
    }

    public function test_errors_become_typed_exceptions(): void
    {
        $this->expectException(NotFoundException::class);
        ResponseDecoder::envelope(MockResponse::problem(404, 'not-found', 'Furni not found.'));
    }

    public function test_an_access_proxy_login_page_is_explained(): void
    {
        try {
            ResponseDecoder::envelope(new Response(200, new Headers(['Content-Type' => 'text/html; charset=utf-8']), '<html>Sign in</html>'));
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('received text/html', $e->getMessage());
            self::assertStringContainsString('access proxy', $e->getMessage());
            self::assertSame('<html>Sign in</html>', $e->response()->body());
        }
    }

    public function test_redirects_are_never_followed_and_are_explained(): void
    {
        try {
            ResponseDecoder::envelope(new Response(302, new Headers(['Location' => 'https://login.example.test/', 'X-Request-Id' => 'RID'])));
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('redirect (HTTP 302 to https://login.example.test/)', $e->getMessage());
            self::assertSame('RID', $e->requestId());
            self::assertStringEndsWith('[request RID]', $e->getMessage());
        }
    }

    public function test_broken_json(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('not valid JSON');
        ResponseDecoder::envelope(MockResponse::json(200, '{"data": '));
    }

    public function test_json_without_an_envelope(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('without the {data, meta} envelope');
        ResponseDecoder::envelope(MockResponse::json(200, ['classname' => 'throne']));
    }

    public function test_meta_that_violates_the_contract_carries_the_response(): void
    {
        try {
            ResponseDecoder::envelope(MockResponse::json(200, ['data' => [], 'meta' => ['generated_at' => '2026-09-17T10:00:00Z']]));
            self::fail('expected UnexpectedResponseException');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('meta.freshness', $e->getMessage());
            self::assertSame(MockResponse::REQUEST_ID, $e->requestId());
        }
    }

    public function test_bodiless_success_statuses(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        ResponseDecoder::envelope(new Response(204));
    }

    public function test_json_media_type_parameters_are_ignored(): void
    {
        $response = new Response(200, new Headers(['Content-Type' => 'Application/JSON; charset=utf-8']), (string) json_encode(['data' => 1, 'meta' => MockResponse::meta()]));

        self::assertSame(1, ResponseDecoder::envelope($response)->data);
    }
}
