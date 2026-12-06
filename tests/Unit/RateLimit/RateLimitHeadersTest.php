<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\RateLimit;

use DateTimeImmutable;
use Furni\Http\Headers;
use Furni\RateLimit\RateLimitSnapshot;
use Furni\RateLimit\StructuredFieldList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Header forms as the implementation emits them (app/Platform/Quota/ChargeResult.php at 2612e62).
 */
final class RateLimitHeadersTest extends TestCase
{
    private const POLICY = '"burst";q=120;w=15, "ip";q=240;w=12, "daily";q=250000;w=86400, "streams";q=10;w=0, "upstream";q=500;w=86400';

    private const STATE = '"burst";r=118;t=1, "ip";r=239;t=1, "daily";r=249797;t=43210';

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-09-17T10:00:00Z');
    }

    public function test_the_full_charged_response(): void
    {
        $snapshot = RateLimitSnapshot::fromHeaders(new Headers([
            'RateLimit-Policy' => self::POLICY,
            'RateLimit' => self::STATE,
            'X-RateLimit-Cost' => '2',
            'X-RateLimit-Limit' => '250000',
            'X-RateLimit-Remaining' => '249797',
            'X-RateLimit-Reset' => (string) gmmktime(0, 0, 0, 9, 18, 2026),
        ]), self::now());

        self::assertSame(['burst', 'ip', 'daily', 'streams', 'upstream'], array_keys($snapshot->layers));
        $burst = $snapshot->layer('burst');
        self::assertNotNull($burst);
        self::assertSame(120, $burst->limit);
        self::assertSame(15, $burst->windowSeconds);
        self::assertSame(118, $burst->remaining);
        self::assertSame(1, $burst->resetSeconds);
        self::assertSame(8.0, $burst->refillPerSecond());
        self::assertSame('2026-09-17T10:00:01+00:00', $burst->resetsAt()?->format(DATE_ATOM));

        $streams = $snapshot->layer('streams');
        self::assertNotNull($streams);
        self::assertSame(0, $streams->windowSeconds);
        self::assertNull($streams->refillPerSecond(), 'a zero window is a concurrency limit, not a refill');
        self::assertNull($streams->remaining, 'policy-only layers carry no state');

        self::assertSame(2, $snapshot->cost);
        self::assertSame(250000, $snapshot->legacyDaily?->limit);
        self::assertSame(249797, $snapshot->legacyDaily->remaining);
        self::assertSame('2026-09-18T00:00:00+00:00', $snapshot->legacyDaily->resetsAt?->format(DATE_ATOM));
        self::assertFalse($snapshot->degraded);
        self::assertTrue($snapshot->authoritative);
        self::assertTrue($snapshot->hasLimits());
    }

    public function test_a_burst_refusal_only_reports_the_evaluated_layers(): void
    {
        $snapshot = RateLimitSnapshot::fromHeaders(new Headers([
            'RateLimit-Policy' => self::POLICY,
            'RateLimit' => '"burst";r=0;t=3, "daily";r=249797;t=43210',
        ]), self::now());

        self::assertSame(0, $snapshot->layer('burst')?->remaining);
        self::assertNull($snapshot->layer('ip')?->remaining);
        self::assertSame(240, $snapshot->layer('ip')?->limit);
    }

    public function test_the_degraded_quota_store(): void
    {
        $snapshot = RateLimitSnapshot::fromHeaders(new Headers([
            'RateLimit-Policy' => '"burst";q=15;w=15',
            'RateLimit' => '"burst";r=14;t=1',
            'X-RateLimit-Cost' => '1',
            'X-RateLimit-Degraded' => 'true',
        ]), self::now());

        self::assertTrue($snapshot->degraded);
        self::assertSame(['burst'], array_keys($snapshot->layers));
        self::assertNull($snapshot->legacyDaily);
    }

    public function test_keyless_responses_carry_only_a_zero_cost(): void
    {
        $snapshot = RateLimitSnapshot::fromHeaders(new Headers(['X-RateLimit-Cost' => '0']), self::now());

        self::assertSame(0, $snapshot->cost);
        self::assertFalse($snapshot->hasLimits());
    }

    public function test_uncharged_responses_omit_the_legacy_remaining(): void
    {
        $snapshot = RateLimitSnapshot::fromHeaders(new Headers(['X-RateLimit-Cost' => '0', 'X-RateLimit-Limit' => '10000']), self::now());

        self::assertSame(10000, $snapshot->legacyDaily?->limit);
        self::assertNull($snapshot->legacyDaily->remaining);
    }

    /** @return iterable<string, array{string|null, bool}> */
    public static function ages(): iterable
    {
        yield 'origin (no Age)' => [null, true];
        yield 'Age 0' => ['0', true];
        yield 'shared cache hit' => ['37', false];
        yield 'garbage Age is ignored' => ['soon', true];
    }

    #[DataProvider('ages')]
    public function test_shared_cache_hits_are_not_authoritative(?string $age, bool $authoritative): void
    {
        $headers = ['RateLimit' => '"burst";r=5;t=1'] + ($age === null ? [] : ['Age' => $age]);

        self::assertSame($authoritative, RateLimitSnapshot::fromHeaders(new Headers($headers), self::now())->authoritative);
    }

    public function test_the_parser_is_lenient_and_forward_compatible(): void
    {
        $members = StructuredFieldList::parse(' burst ;q=5 ;w=1 , "future";q=1;x-new=abc;flag, "quoted, name";q=2, ;broken, "neg";q=-3, "dec";q=1.5, "unterminated;q=1');

        self::assertSame([
            ['name' => 'burst', 'params' => ['q' => 5, 'w' => 1]],
            ['name' => 'future', 'params' => ['q' => 1, 'x-new' => 'abc', 'flag' => true]],
            ['name' => 'quoted, name', 'params' => ['q' => 2]],
            ['name' => 'neg', 'params' => ['q' => -3]],
            ['name' => 'dec', 'params' => ['q' => 1.5]],
        ], $members);
    }

    public function test_negative_or_fractional_quota_values_are_not_trusted(): void
    {
        $snapshot = RateLimitSnapshot::fromHeaders(new Headers(['RateLimit-Policy' => '"neg";q=-3;w=1, "dec";q=1.5;w=1']), self::now());

        self::assertNull($snapshot->layer('neg')?->limit);
        self::assertNull($snapshot->layer('dec')?->limit);
    }

    public function test_absent_and_empty_headers(): void
    {
        self::assertSame([], StructuredFieldList::parse(null));
        self::assertSame([], StructuredFieldList::parse('  '));
        self::assertSame([], RateLimitSnapshot::fromHeaders(new Headers(), self::now())->layers);
        self::assertNull(RateLimitSnapshot::fromHeaders(new Headers(['X-RateLimit-Cost' => 'two']), self::now())->cost);
    }

    public function test_unknown_parameters_are_kept(): void
    {
        $layer = RateLimitSnapshot::fromHeaders(new Headers(['RateLimit' => '"burst";r=3;t=1;pk=abc']), self::now())->layer('burst');

        self::assertSame(['pk' => 'abc'], $layer?->extra);
    }
}
