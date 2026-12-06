<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Exceptions\TransportException;
use Furni\Http\GuzzleTransport;
use Furni\Http\Headers;
use Furni\Http\Request;
use Furni\Http\Response;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class GuzzleTransportTest extends TestCase
{
    public function test_responses_of_every_status_are_returned_not_thrown(): void
    {
        $seen = [];
        $mock = new MockHandler([
            static function (RequestInterface $r, array $options) use (&$seen): PsrResponse {
                $seen[] = [$r, $options];

                return new PsrResponse(404, ['Content-Type' => 'application/problem+json', 'X-Request-Id' => 'RID'], '{"type":"x"}');
            },
        ]);
        $transport = new GuzzleTransport(2.0, 7.0, $mock);

        $response = $transport->send(new Request('GET', 'https://api.furni.info/v1/furni/nope', new Headers(['Accept' => 'application/json'])));

        self::assertSame(404, $response->status);
        self::assertSame('RID', $response->headers->get('x-request-id'));
        self::assertSame('{"type":"x"}', $response->body);
        self::assertSame('https://api.furni.info/v1/furni/nope', $response->request?->url);

        [$psr, $options] = $seen[0];
        self::assertSame('application/json', $psr->getHeaderLine('Accept'));
        self::assertFalse($options['allow_redirects']);
        self::assertFalse($options['http_errors']);
        self::assertTrue($options['decode_content']);
        self::assertSame(2.0, $options['connect_timeout']);
        self::assertSame(7.0, $options['timeout']);
    }

    public function test_a_request_body_and_method_reach_the_wire_for_a_single_and_a_concurrent_send(): void
    {
        $seen = [];
        $handler = static function (RequestInterface $r) use (&$seen): PsrResponse {
            $seen[] = [$r->getMethod(), (string) $r->getBody(), $r->getHeaderLine('Content-Type')];

            return new PsrResponse(200, [], '{}');
        };
        $transport = new GuzzleTransport(handler: new MockHandler([$handler, $handler, $handler]));
        $post = new Request('POST', 'https://api.furni.info/v1/rooms/composed', new Headers(['Content-Type' => 'application/json']), body: '{"spec":{}}');

        $transport->send($post);
        $transport->sendConcurrently([$post, new Request('DELETE', 'https://api.furni.info/v1/rooms/composed/x')], 2);

        self::assertSame([['POST', '{"spec":{}}', 'application/json'], ['POST', '{"spec":{}}', 'application/json'], ['DELETE', '', '']], $seen);
    }

    public function test_network_failures_become_transport_exceptions(): void
    {
        $request = new Request('GET', 'https://api.furni.info/v1/meta/health');
        $mock = new MockHandler([new ConnectException('cURL error 7: Failed to connect', new PsrRequest('GET', $request->url))]);

        try {
            (new GuzzleTransport(handler: $mock))->send($request);
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertSame($request->url, $e->request()->url);
            self::assertStringContainsString('Could not reach Furni.info (GET https://api.furni.info/v1/meta/health)', $e->getMessage());
            self::assertNull($e->getPrevious(), 'never chained: it would retain the request as sent');
            self::assertSame(ConnectException::class, $e->diagnostics()['type']);
        }
    }

    public function test_concurrent_results_come_back_in_input_order(): void
    {
        $mock = new MockHandler([
            new PsrResponse(200, [], 'a'),
            new ConnectException('boom', new PsrRequest('GET', 'https://x.test/b')),
            new PsrResponse(503, [], 'c'),
        ]);
        $requests = [
            new Request('GET', 'https://x.test/a'),
            new Request('GET', 'https://x.test/b'),
            new Request('GET', 'https://x.test/c'),
        ];

        $results = (new GuzzleTransport(handler: $mock))->sendConcurrently($requests, 2);

        self::assertCount(3, $results);
        self::assertInstanceOf(Response::class, $results[0]);
        self::assertSame('a', $results[0]->body);
        self::assertInstanceOf(TransportException::class, $results[1]);
        self::assertSame($requests[1]->url, $results[1]->request()->url);
        self::assertInstanceOf(Response::class, $results[2]);
        self::assertSame(503, $results[2]->status);
        self::assertSame([], (new GuzzleTransport(handler: new MockHandler()))->sendConcurrently([], 4));
    }
}
