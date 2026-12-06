<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\RateLimit;

use DateTimeImmutable;
use Furni\Http\Headers;
use Furni\RateLimit\BudgetPacer;
use Furni\RateLimit\CostLedger;
use Furni\RateLimit\RateLimitSnapshot;
use Furni\RateLimit\RateLimitState;
use Furni\Testing\FakeClock;
use PHPUnit\Framework\TestCase;

final class RateLimitStateTest extends TestCase
{
    /** @param array<string, string> $headers */
    private static function snapshot(array $headers, string $at = '2026-09-17T10:00:00Z'): RateLimitSnapshot
    {
        return RateLimitSnapshot::fromHeaders(new Headers($headers), new DateTimeImmutable($at));
    }

    public function test_authoritative_observations_merge_per_layer(): void
    {
        $state = new RateLimitState();
        $state->observe(self::snapshot(['RateLimit-Policy' => '"burst";q=25;w=42, "ip";q=240;w=12', 'RateLimit' => '"burst";r=20;t=1, "ip";r=200;t=1']));
        $state->observe(self::snapshot(['RateLimit' => '"burst";r=0;t=5'], '2026-09-17T10:00:03Z'));

        self::assertSame(0, $state->layer('burst')?->remaining);
        self::assertSame(25, $state->layer('burst')->limit, 'policy survives a state-only update');
        self::assertSame(200, $state->layer('ip')?->remaining, 'layers absent from a refusal keep their last value');
        self::assertSame('2026-09-17T10:00:03+00:00', $state->observedAt()?->format(DATE_ATOM));
        self::assertTrue($state->isAuthoritative());
    }

    public function test_shared_cache_headers_are_noted_but_never_merged(): void
    {
        $state = new RateLimitState();
        $state->observe(self::snapshot(['RateLimit' => '"burst";r=20;t=1']));
        $state->observe(self::snapshot(['RateLimit' => '"burst";r=99;t=1', 'Age' => '120'], '2026-09-17T10:00:05Z'));

        self::assertSame(20, $state->layer('burst')?->remaining);
        self::assertFalse($state->isAuthoritative());
        self::assertSame('2026-09-17T10:00:05+00:00', $state->lastSeenAt()?->format(DATE_ATOM));
        self::assertSame('2026-09-17T10:00:00+00:00', $state->observedAt()?->format(DATE_ATOM));
    }

    public function test_keyless_responses_do_not_disturb_the_picture(): void
    {
        $state = new RateLimitState();
        $state->observe(self::snapshot(['RateLimit' => '"burst";r=20;t=1']));
        $state->observe(self::snapshot(['X-RateLimit-Cost' => '0']));

        self::assertSame(20, $state->layer('burst')?->remaining);
        self::assertTrue($state->isAuthoritative());
    }

    public function test_degraded_state(): void
    {
        $state = new RateLimitState();
        self::assertFalse($state->isDegraded());

        $state->observe(self::snapshot(['RateLimit' => '"burst";r=14;t=1', 'X-RateLimit-Degraded' => 'true']));
        self::assertTrue($state->isDegraded());
    }

    public function test_the_cost_ledger_learns_only_from_charged_successes(): void
    {
        $ledger = new CostLedger();

        self::assertSame(2, $ledger->expected('furni.index'), 'not seen yet: what the contract declares (x-furni-cost)');
        self::assertSame(1, $ledger->expected('hotels.index'));
        self::assertSame(2, $ledger->expected('hotels.index+include=presence'), 'plus the embed\'s declared cost');
        self::assertSame(1, $ledger->expected('no.such.operation'), 'an operation the registry does not know: the contract default of 1');
        self::assertFalse($ledger->isLearned('furni.index'));

        $ledger->record('furni.index', 400, 0);   // uncharged validation error says nothing about cost
        $ledger->record('furni.index', 401, 0);
        self::assertFalse($ledger->isLearned('furni.index'));

        $ledger->record('furni.index', 200, 2);
        $ledger->record('furni.show', 304, 1);     // a 304 is charged its normal cost
        $ledger->record('meta.health', 200, 0);    // keyless: genuinely free
        $ledger->record(null, 200, 1);             // a raw call to an unknown path
        $ledger->record('furni.show', 200, null);  // no header: nothing learned

        self::assertSame(2, $ledger->expected('furni.index'));
        self::assertSame(1, $ledger->expected('furni.show'));
        self::assertSame(0, $ledger->expected('meta.health'));
        self::assertSame(['furni.index' => 2, 'furni.show' => 1, 'meta.health' => 0], $ledger->learned());
        self::assertSame(4, $ledger->observedTotal());
    }

    public function test_the_pacer_estimates_refill_from_the_policy(): void
    {
        $clock = new FakeClock('2026-09-17T10:00:00Z');
        $state = new RateLimitState();
        $pacer = new BudgetPacer($state, $clock);

        self::assertNull($pacer->available(), 'nothing known yet');
        self::assertSame(0.0, $pacer->delayFor(5), 'unknown budgets never delay');

        // Free-tier-like bucket: 25 units, refilled over 42 s (~0.6/s).
        $state->observe(self::snapshot(['RateLimit-Policy' => '"burst";q=25;w=42', 'RateLimit' => '"burst";r=2;t=38']));

        self::assertEqualsWithDelta(2.0, $pacer->available(), 0.0001);
        self::assertEqualsWithDelta(3 / (25 / 42), $pacer->delayFor(5), 0.0001);
        self::assertSame(0.0, $pacer->delayFor(2));

        $clock->advance(10.0);
        self::assertEqualsWithDelta(2 + 10 * 25 / 42, $pacer->available(), 0.0001);

        $clock->advance(1000.0);
        self::assertSame(25.0, $pacer->available(), 'never more than the bucket');
        self::assertSame(0.0, $pacer->delayFor(100), 'a cost larger than the bucket waits for a full bucket at most');
    }
}
