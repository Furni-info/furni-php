<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Profile;
use Furni\Results\Market\FurniMarket;
use Furni\Results\Market\ItemBook;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * `concurrentlySettled()`: each task's Furni.info error is its result; the batch runs to completion.
 */
final class ConcurrentlySettledTest extends TestCase
{
    private MockTransport $transport;

    private function client(): \Furni\Client
    {
        $fixtures = MarketFixtures::transport();
        $this->transport = new MockTransport(static fn(Request $r): Response => str_contains($r->url, '/furni/rare_fountain/market')
            ? MarketFixtures::unavailable()
            : $fixtures->send($r));
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    public function test_each_failure_stays_with_its_task(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL);

        $results = $client->concurrentlySettled(
            static fn() => $nl->furni()->item('throne')->market()->get(),
            static fn() => $nl->furni()->item('rare_fountain')->market()->get(),            // 503
            static fn() => $nl->furni()->item('rare_parasol')->market()->get(),             // no route: 404
            static fn() => $nl->market()->offers()->filter(ltd: false)->page(),            // not_collected
            static fn() => $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->get(),
        );

        self::assertInstanceOf(FurniMarket::class, $results[0]);
        self::assertInstanceOf(TemporarilyUnavailableException::class, $results[1]);
        self::assertInstanceOf(NotFoundException::class, $results[2]);
        self::assertInstanceOf(DataUnavailableException::class, $results[3]);
        self::assertInstanceOf(ItemBook::class, $results[4], 'the batch ran to completion');
        self::assertCount(5, $this->transport->sent(), 'every task was sent once');
    }

    public function test_a_bug_in_a_task_still_fails_fast(): void
    {
        $client = $this->client();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('a bug');
        $client->concurrentlySettled(
            static fn() => $client->hotel(Hotel::NL)->market()->prices()->page(),
            static fn() => throw new RuntimeException('a bug'),
        );
    }

    public function test_without_failures_it_is_concurrently(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL);
        $tasks = [static fn() => $nl->market()->prices()->page(), static fn() => $nl->market()->ltd()->page()];

        $settled = $client->concurrentlySettled(...$tasks);
        $plain = $client->concurrently(...$tasks);

        self::assertSame(count($plain), count($settled));
        self::assertSame($plain->execution()->requests, $settled->execution()->requests);
        $first = $settled[0];
        self::assertInstanceOf(\Furni\Results\Page::class, $first, 'a result is T or the task\'s FurniException: narrow before use');
        self::assertSame(MockResponse::REQUEST_ID, $first->response()->requestId());
    }

    public function test_get_narrows_a_result_and_rethrows_a_collected_failure(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL);

        $results = $client->concurrentlySettled(
            static fn() => $nl->furni()->item('throne')->market()->get(),
            static fn() => $nl->furni()->item('rare_fountain')->market()->get(),            // 503
        );

        self::assertSame(380, $results->get(0, FurniMarket::class)->head(Hotel::NL)?->currentPrice);
        try {
            $results->get(0, ItemBook::class);
            self::fail('another type');
        } catch (\UnexpectedValueException $e) {
            self::assertStringContainsString('Task 0 returned Furni\\Results\\Market\\FurniMarket, not Furni\\Results\\Market\\ItemBook.', $e->getMessage());
        }

        $this->expectException(TemporarilyUnavailableException::class);
        $results->get(1, FurniMarket::class);
    }
}
