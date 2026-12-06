<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Exceptions\FanOutLimitException;
use Furni\Execution\FanOutPhase;
use Furni\FurniData;
use Furni\HotelData;
use Furni\Tests\Support\Synthetic\SyntheticData;
use Furni\Tests\Support\Synthetic\SyntheticEnrichedQuery;
use Furni\Tests\Support\Synthetic\SyntheticWorld;

/**
 * Freezes fan-out safety.  Runs on a synthetic family, the
 * presence embed and the furni families.
 */
final class FanOutSafetyTest extends FansiteTestCase
{
    // ----

    public function test_large_enriched_page_is_refused_before_any_request_active(): void
    {
        $query = SyntheticEnrichedQuery::on($this->fansiteWith(SyntheticWorld::entries(200)))->with(SyntheticData::Notes, SyntheticData::Parts);

        try {
            $query->page(limit: 100);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Initial, $e->phase);
            self::assertSame(200, $e->fanOut);
            self::assertSame(100, $e->limit);
            self::assertSame(0, $this->transport->sentCount());
        }
    }

    public function test_continuation_pages_count_against_the_limit_and_never_truncate_active(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 12];                                                  // 4 pages at 3 per page
        $world->partsTotal = true;

        try {
            SyntheticEnrichedQuery::on($this->fansiteWith($world))->with(SyntheticData::Parts)->fanOutLimit(2)->page(limit: 1);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Continuation, $e->phase);                  // after some work: documented
            self::assertGreaterThan(0, $this->transport->sentCount());
        }
    }

    public function test_allow_partial_never_masks_a_fan_out_violation_active(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 12];

        $this->expectException(FanOutLimitException::class);
        SyntheticEnrichedQuery::on($this->fansiteWith($world))->with(SyntheticData::Parts)->fanOutLimit(2)->allowPartial()->page(limit: 1);
    }

    public function test_explicit_limit_and_unbounded_stream_opt_in_active(): void
    {
        $query = SyntheticEnrichedQuery::on($this->fansiteWith(SyntheticWorld::entries(250)))->with(SyntheticData::Notes);

        $query->fanOutLimit(150)->page(limit: 150);                                 // allowed: explicit

        $this->expectException(FanOutLimitException::class);
        $query->stream();                                                           // unbounded x relations: refused
    }

    public function test_plain_streaming_and_server_embeds_are_not_fan_out_active(): void
    {
        foreach ($this->fansiteWith(new \Furni\Tests\Support\SyntheticChangelog(\Furni\Tests\Support\SyntheticChangelog::entries(400)))->meta()->changelog()->take(400)->stream() as $entry) {
            // walking a collection page by page is always allowed
        }
        self::assertSame(2, $this->transport->sentCount());                         // 200 + 200

        self::assertSame(0, $this->fansite()->hotels()->with(HotelData::Presence)->plan()->initialFanOut);
    }

    public function test_plan_is_inspectable_without_io_active(): void
    {
        $plan = SyntheticEnrichedQuery::on($this->fansiteWith(SyntheticWorld::entries(20)))->with(SyntheticData::Notes, SyntheticData::Parts)->take(15)->plan();

        self::assertSame(30, $plan->initialFanOut);
        self::assertSame(0, $this->transport->sentCount());
    }

    // ---- the same guarantees on the furni catalogue ----

    public function test_large_enriched_page_is_refused_before_any_request(): void
    {

        $query = $this->fansite()->furni()->with(FurniData::Details, FurniData::Revisions);

        try {
            $query->page(limit: 100);
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Initial, $e->phase);
            self::assertSame(200, $e->fanOut);
            self::assertSame(100, $e->limit);
            self::assertSame(0, $this->transport->sentCount());
        }
    }

    public function test_continuation_pages_count_against_the_limit_and_never_truncate(): void
    {

        // Fixture: 'hc_chr' has revision_count 450 → 3 revision pages at limit 200. Limit 2 allows 1 + 1 only.
        $query = $this->fansite()->furni()->with(FurniData::Revisions)->fanOutLimit(2);

        try {
            $query->get('hc_chr');
            self::fail('expected FanOutLimitException');
        } catch (FanOutLimitException $e) {
            self::assertSame(FanOutPhase::Continuation, $e->phase);                  // after some work: documented
            self::assertGreaterThan(0, $this->transport->sentCount());
        }
    }

    public function test_allow_partial_never_masks_a_fan_out_violation(): void
    {

        $this->expectException(FanOutLimitException::class);
        $this->fansite()->furni()->with(FurniData::Revisions)->fanOutLimit(2)->allowPartial()->get('hc_chr');
    }

    public function test_explicit_limit_and_unbounded_stream_opt_in(): void
    {

        $furni = $this->fansite()->furni();

        $furni->with(FurniData::Revisions)->fanOutLimit(250)->page(limit: 250);     // allowed: explicit

        $this->expectException(FanOutLimitException::class);
        $furni->with(FurniData::Names)->stream();                                   // unbounded x relations: refused
    }

    public function test_plain_streaming_is_not_fan_out(): void
    {

        foreach ($this->fansiteWith(new \Furni\Tests\Support\SyntheticCatalogue(1500))->furni()->take(1000)->stream() as $entry) {
            // walking the catalogue page by page is always allowed
        }
        self::assertSame(2, $this->transport->sentCount());                         // 500 + 500
    }

    public function test_plan_is_inspectable_without_io(): void
    {

        $plan = $this->fansite()->furni()->search('angel')->with(FurniData::Details, FurniData::Revisions)->plan();

        self::assertSame(30, $plan->initialFanOut);
        self::assertSame(31, $plan->estimatedCost()->max);
        self::assertSame(0, $this->transport->sentCount());
    }
}
