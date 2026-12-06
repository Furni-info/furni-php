<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use LogicException;
use PHPUnit\Framework\TestCase;

final class MockTransportTest extends TestCase
{
    public function test_queued_responses_are_answered_in_order_and_recorded(): void
    {
        $transport = (new MockTransport())->push(new Response(200, body: 'one'), static fn(Request $r): Response => new Response(201, body: $r->url));

        self::assertSame('one', $transport->send(new Request('GET', 'https://x.test/1'))->body);
        self::assertSame('https://x.test/2', $transport->send(new Request('GET', 'https://x.test/2'))->body);
        self::assertSame(2, $transport->sentCount());
        self::assertSame('https://x.test/2', $transport->lastRequest()?->url);
        self::assertSame(0, $transport->pendingCount());
    }

    public function test_responses_remember_their_request(): void
    {
        $request = new Request('GET', 'https://x.test/1');
        $response = (new MockTransport())->push(MockResponse::envelope([]))->send($request);

        self::assertSame($request, $response->request);
    }

    public function test_the_handler_answers_when_the_queue_is_empty(): void
    {
        $transport = new MockTransport(static fn(Request $r): Response => new Response(200, body: 'fallback'));

        self::assertSame('fallback', $transport->send(new Request('GET', 'https://x.test'))->body);
    }

    public function test_an_unanswered_request_is_a_test_bug(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no response queued for GET https://x.test');
        (new MockTransport())->send(new Request('GET', 'https://x.test'));
    }

    public function test_network_failures_can_be_simulated(): void
    {
        $failure = new TransportException('connection reset', new Request('GET', 'https://placeholder.test'));
        $transport = (new MockTransport())->push($failure, new Response(200));

        $results = $transport->sendConcurrently([new Request('GET', 'https://x.test/a'), new Request('GET', 'https://x.test/b')], 6);

        self::assertInstanceOf(TransportException::class, $results[0]);
        self::assertSame('https://x.test/a', $results[0]->request()->url);
        self::assertInstanceOf(Response::class, $results[1]);
    }
}
