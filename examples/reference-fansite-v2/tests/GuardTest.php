<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use FurniClubV2\Guard\Guard;
use FurniClubV2\Guard\GuardedTransport;
use FurniClubV2\Guard\GuardRefused;
use FurniClubV2\Guard\Limits;
use FurniClubV2\Guard\Store;
use PHPUnit\Framework\TestCase;

/** The guard's rules, with a clock the test moves. */
final class GuardTest extends TestCase
{
    private string $dir;
    private float $clock = 1_800_000_000.0;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/furni-club-guard-unit-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    private function guard(Limits $limits, string $visitor = 'a'): Guard
    {
        return new Guard(new Store($this->dir), $limits, $visitor, fn(): float => $this->clock);
    }

    public function test_a_bucket_refuses_when_empty_says_when_to_come_back_and_refills_with_time(): void
    {
        $guard = $this->guard(new Limits(pageCapacity: 2, pageRefill: 0.5));
        self::assertNull($guard->admitRequest(false));
        self::assertNull($guard->admitRequest(false));
        $refusal = $guard->admitRequest(false);
        self::assertNotNull($refusal);
        self::assertSame(429, $refusal->status());
        self::assertSame(2, $refusal->retryAfter);

        $this->clock += 2.0;
        self::assertNull($guard->admitRequest(false), 'two seconds refill one token');
    }

    public function test_visitors_have_their_own_buckets(): void
    {
        $limits = new Limits(pageCapacity: 1, pageRefill: 0.0001);
        self::assertNull($this->guard($limits, 'a')->admitRequest(false));
        self::assertNotNull($this->guard($limits, 'a')->admitRequest(false));
        self::assertNull($this->guard($limits, 'b')->admitRequest(false));
    }

    public function test_the_daily_budget_is_shared_by_every_visitor_and_resets_at_midnight_utc(): void
    {
        $limits = new Limits(spendCapacity: 100, dailyBudget: 5, requestCap: 100);
        self::assertNull($this->guard($limits, 'a')->reserveDispatches(3));
        self::assertNull($this->guard($limits, 'b')->reserveDispatches(2));
        $refusal = $this->guard($limits, 'c')->reserveDispatches(1);
        self::assertNotNull($refusal);
        self::assertSame('busy', $refusal->kind);
        self::assertSame(503, $refusal->status());
        self::assertSame(5, $this->guard($limits)->usedToday(), 'a refused call is not counted');

        $this->clock += 86400.0;
        self::assertNull($this->guard($limits, 'c')->reserveDispatches(1), 'a new UTC day, a new budget');
    }

    public function test_a_request_cannot_make_more_calls_than_the_cap(): void
    {
        $guard = $this->guard(new Limits(spendCapacity: 100, requestCap: 3));
        self::assertNull($guard->reserveDispatches(2));
        self::assertNull($guard->reserveDispatches(1));
        self::assertSame('request-cap', $guard->reserveDispatches(1)?->kind);
    }

    public function test_the_guarded_transport_never_sends_a_refused_call(): void
    {
        $inner = (new MockTransport())->push(UserFixtures::resolve())->push(UserFixtures::resolve());
        $transport = new GuardedTransport($inner, $this->guard(new Limits(spendCapacity: 1, spendRefill: 0.0001)));
        $client = Furni::client('test-key', transport: $transport);

        $client->hotel(Hotel::NL)->users()->find('Example-One');
        self::assertSame(1, $inner->sentCount());

        $this->expectException(GuardRefused::class);
        try {
            $client->hotel(Hotel::NL)->users()->find('Example-Two');
        } finally {
            self::assertSame(1, $inner->sentCount(), 'the second call was refused before it was sent');
        }
    }

    public function test_the_render_proxy_keeps_only_the_options_a_render_address_has(): void
    {
        self::assertSame('/render/avatar/x.webp?action=wav&gesture=sml', render_proxy_allowed_query('/render/avatar/x.webp?action=wav&gesture=sml&evil=1&admin=true'));
        self::assertSame('/render/furni/throne.webp', render_proxy_allowed_query('/render/furni/throne.webp?limit=1000&page=9'));
        self::assertSame('/render/furni/throne.webp?state=1', render_proxy_allowed_query('/render/furni/throne.webp?state=1&state=2'), 'an option counts once');
        self::assertSame('/render/furni/throne.webp', render_proxy_allowed_query('/render/furni/throne.webp?state='.str_repeat('9', 500)), 'a long value is dropped');
    }

    public function test_a_stale_or_future_watermark_is_refused(): void
    {
        $now = 1_800_000_000;
        self::assertFalse(guard_watermark_stale(new \DateTimeImmutable('@'.($now - 600)), $now));
        self::assertTrue(guard_watermark_stale(new \DateTimeImmutable('@'.($now - 7200)), $now));
        self::assertTrue(guard_watermark_stale(new \DateTimeImmutable('@'.($now + 3600)), $now));
    }

    public function test_the_image_proxy_has_its_own_bucket_and_never_spends_the_apis(): void
    {
        $guard = $this->guard(new Limits(spendCapacity: 2.0, pageCapacity: 2.0));

        for ($i = 0; $i < 300; $i++) {
            self::assertNull($guard->admitProxy(), 'picture '.$i);
        }
        $refused = $guard->admitProxy();
        self::assertNotNull($refused, 'a ceiling per visitor stays');
        self::assertSame(429, $refused->status());
        self::assertNull($guard->reserveDispatches(2), 'the API bucket is untouched');
        self::assertNull($guard->admitRequest(false), 'so is the page bucket');

        $this->clock += 1.0;
        self::assertNull($guard->admitProxy(), 'it refills, 20 a second');
        $other = $this->guard(new Limits(proxyCapacity: 1.0), 'other');
        self::assertNull($other->admitProxy(), 'another visitor has their own bucket');
        self::assertNotNull($other->admitProxy());
    }
}
