<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Client;
use Furni\Exceptions\RateLimitExceededException;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * Every attempt is accounted for: logical requests are distinct from dispatched attempts, costs
 * are summed across attempts, retries are explained, and accounting is local to one operation.
 */
final class AttemptAccountingTest extends TestCase
{
    private MockTransport $transport;

    private Client $client;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
        $clock = new FakeClock();
        $this->client = Furni::client('k', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock));
    }

    private static function health(string $cost): Response
    {
        return MockResponse::envelope(['api' => 'ok', 'datasets' => [], 'checked_at' => '2026-09-17T10:00:05Z'], null, ['X-RateLimit-Cost' => $cost]);
    }

    private static function burst(string $cost): Response
    {
        return MockResponse::problem(429, 'rate-limit-exceeded', 'Burst.', ['layer' => 'burst'], ['Retry-After' => '1', 'X-RateLimit-Cost' => $cost]);
    }

    public function test_a_single_successful_attempt(): void
    {
        $this->transport->push(self::health('1'));

        $report = $this->client->meta()->health()->get()->execution();

        self::assertSame(1, $report->requests);
        self::assertSame(1, $report->network);
        self::assertSame(0, $report->retries);
        self::assertSame(1, $report->cost);
        self::assertCount(1, $report->steps[0]->attempts);
        self::assertSame(200, $report->steps[0]->attempts[0]->status);
    }

    public function test_http_retries_are_counted_and_their_costs_summed(): void
    {
        $this->transport->push(self::burst('1'), self::health('2'));

        $report = $this->client->meta()->health()->get()->execution();

        self::assertSame(1, $report->requests, 'one logical request');
        self::assertSame(2, $report->network, 'two attempts were dispatched');
        self::assertSame(1, $report->retries);
        self::assertSame(3, $report->cost, 'every reported cost counts, not only the last');

        [$first, $second] = $report->steps[0]->attempts;
        self::assertSame([1, 429, 1, 'rate', 1.0], [$first->number, $first->status, $first->cost, $first->retryReason, $first->waitAfterSeconds]);
        self::assertSame([2, 200, 2, null, null], [$second->number, $second->status, $second->cost, $second->retryReason, $second->waitAfterSeconds]);
        self::assertSame(MockResponse::REQUEST_ID, $first->requestId);
        self::assertSame(3, $report->steps[0]->cost);
    }

    public function test_transport_failures_are_attempts_too(): void
    {
        $this->transport->push(new TransportException('connection reset', new Request('GET', 'https://x.test')), self::health('1'));

        $report = $this->client->meta()->health()->get()->execution();

        self::assertSame(2, $report->network);
        self::assertSame(1, $report->retries);
        self::assertSame(1, $report->cost);
        [$failed, $ok] = $report->steps[0]->attempts;
        self::assertNull($failed->status);
        self::assertStringContainsString('connection reset', (string) $failed->failure);
        self::assertSame('transport', $failed->retryReason);
        self::assertNotNull($failed->waitAfterSeconds);
        self::assertSame(200, $ok->status);
    }

    public function test_a_final_http_error_explains_its_attempts(): void
    {
        $this->transport->push(self::burst('1'), self::burst('1'));

        try {
            $this->client->meta()->health()->get();
            self::fail('expected RateLimitExceededException');
        } catch (RateLimitExceededException $e) {
            $log = $e->response()->attemptLog();
            self::assertCount(2, $log);
            self::assertSame([429, 429], [$log[0]->status, $log[1]->status]);
            self::assertSame(2, $e->response()->attempts());
        }
    }

    public function test_a_final_transport_failure_explains_its_attempts(): void
    {
        $this->transport->push(
            new TransportException('reset one', new Request('GET', 'https://x.test')),
            new TransportException('reset two', new Request('GET', 'https://x.test')),
        );

        try {
            $this->client->meta()->health()->get();
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertCount(2, $e->attemptLog());
            self::assertStringContainsString('reset one', (string) $e->attemptLog()[0]->failure);
            self::assertStringContainsString('reset two', (string) $e->attemptLog()[1]->failure);
        }
    }

    public function test_accounting_is_local_to_one_operation(): void
    {
        $this->transport->push(self::burst('1'), self::health('1'), self::health('1'));
        $background = $this->client->withProfile(Profile::background());

        $first = $background->meta()->health()->get()->execution();
        $second = $background->meta()->health()->get()->execution();

        self::assertSame(2, $first->network);
        self::assertSame(2, $first->cost);
        self::assertSame(1, $second->network, 'nothing leaks from the previous operation');
        self::assertSame(1, $second->cost);
    }
}
