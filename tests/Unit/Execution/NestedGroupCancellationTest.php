<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Furni;
use Furni\Http\Request;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * Regression : fail-fast must also unwind a task that is waiting on a nested group
 * whose child has not started yet. Previously the child was marked cancelled but its group's
 * waiter was never resumed, and the batch ended in "Scheduler deadlock".
 */
final class NestedGroupCancellationTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures';

    public function test_a_sibling_failure_unwinds_a_task_awaiting_an_unstarted_nested_group(): void
    {
        $transport = MockTransport::fixtures(self::FIXTURES);
        $clock = new FakeClock();
        $client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));
        $after = [];

        try {
            $client->concurrently(
                static function () use ($client, &$after) {
                    $client->furni()->get('throne');
                    try {
                        return $client->concurrently(static fn() => $client->meta()->health()->get()); // not started yet when the sibling fails
                    } finally {
                        $after[] = 'nested finally ran';
                    }
                },
                static function () use ($client): never {
                    $client->furni()->get('hc_chr');
                    throw new \RuntimeException('sibling failed');
                },
            );
            self::fail('expected the sibling failure');
        } catch (\RuntimeException $e) {
            self::assertSame('sibling failed', $e->getMessage());
        }

        self::assertSame(['nested finally ran'], $after, 'the waiting task is unwound, its finally blocks run');
        $paths = array_map(static fn(Request $r): string => (string) parse_url($r->url, PHP_URL_PATH), $transport->sent());
        self::assertSame(['/v1/furni/throne', '/v1/furni/hc_chr'], $paths, 'the cancelled child never dispatched');
        self::assertSame(0, $client->runtime()->coalescing->outstanding());

        // The client stays usable, sequentially and concurrently.
        self::assertSame('degraded', $client->meta()->health()->get()->api->value);
        self::assertCount(1, $client->concurrently(static fn() => $client->hotels()->list()));
    }
}
