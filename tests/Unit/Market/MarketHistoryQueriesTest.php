<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Market;

use Furni\Client;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use Furni\Enums\HistoryPeriod;
use Furni\Enums\HistoryResolution;
use Furni\Enums\HistorySource;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\HotelContextRequiredException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `furni.market.history`: `->furni()->item($cn)->market()->history()` (hourly) through `MarketFixtures`. */
final class MarketHistoryQueriesTest extends TestCase
{
    private MockTransport $transport;

    private function client(): Client
    {
        $fixtures = MarketFixtures::transport();
        $this->transport = new MockTransport(static fn(Request $request) => $fixtures->send($request));

        return Furni::client('test-key', transport: $this->transport);
    }

    private function sentQuery(): string
    {
        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('furni.market.history', $request->operation);

        return (string) parse_url($request->url, PHP_URL_QUERY);
    }

    public function test_an_hourly_week_with_its_gap(): void
    {
        $history = $this->client()->hotel(Hotel::NL)->furni()->item('throne')->market()->history()
            ->resolution(HistoryResolution::Hourly)->period(HistoryPeriod::Days7)->get();

        self::assertSame('hotel=nl&limit=2000&period=7d&resolution=hourly', $this->sentQuery());
        self::assertSame(['throne', Hotel::NL, HistoryResolution::Hourly, 162], [$history->furni->id, $history->hotel, $history->resolution, count($history)]);
        $first = $history->points[0];
        self::assertSame('2026-09-21T10:00:00+00:00', $first->bucket->format('c'));
        self::assertSame([null, null, null], [$first->averagePrice, $first->soldCount, $first->creditVolume], 'no hourly sales fact exists');
        self::assertSame([9, 384, 404, 8], [$first->openOffers, $first->minPrice, $first->maxPrice, $first->samples]);
        self::assertSame(HistorySource::FurniInfo, $first->source, 'a pre- body names no source: our own point');
        self::assertNull($first->credit);

        $buckets = array_map(static fn($p): string => $p->bucket->format('Y-m-d\TH:i'), $history->points);
        self::assertSame(['2026-09-24T00:00', '2026-09-24T01:00', '2026-09-24T08:00'], array_values(array_filter($buckets, static fn(string $b): bool => str_starts_with($b, '2026-09-24') && $b < '2026-09-24T09')), 'the six gap hours have no point, never a zero');
        $quiet = array_values(array_filter($history->points, static fn($p): bool => $p->bucket->format('Y-m-d\TH:i:s\Z') === MarketFixtures::HISTORY_QUIET));
        self::assertCount(1, $quiet, 'an observed hour with nothing listed is a point, not a gap');
        self::assertSame([0, null, null, 8], [$quiet[0]->openOffers, $quiet[0]->minPrice, $quiet[0]->maxPrice, $quiet[0]->samples]);
        self::assertSame('2026-09-28T09:00:00+00:00', $history->meta()->freshness->asOf->format('c'));
        self::assertSame(AvailabilityState::Available, $history->meta()->availability->state);
    }

    public function test_pages_streams_and_bounds(): void
    {
        $history = $this->client()->hotel(Hotel::NL)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Hourly);

        $page = $history->page(limit: 100);
        self::assertSame([100, 'o100'], [count($page), $page->nextCursor]);
        $second = $history->page(limit: 100, cursor: 'o100');
        self::assertSame([62, null], [count($second), $second->nextCursor]);

        self::assertCount(162, iterator_to_array($history->stream(), false));
        self::assertCount(5, $history->take(5)->list());
        self::assertSame('2026-09-21T10:00:00+00:00', $history->first()?->bucket->format('c'));
    }

    public function test_between_is_whole_days_and_replaces_the_period(): void
    {
        $history = $this->client()->hotel(Hotel::NL)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Hourly);

        $history->period(HistoryPeriod::Days7)->between(new \DateTimeImmutable('2026-09-22T15:30:00Z'), '2026-09-25')->page();
        self::assertSame('from=2026-09-22&hotel=nl&resolution=hourly&to=2026-09-25', $this->sentQuery());

        $history->between('2026-09-22')->period(HistoryPeriod::Days14)->page();
        self::assertSame('hotel=nl&period=14d&resolution=hourly', $this->sentQuery(), 'period() replaces between()');

        $this->expectException(\InvalidArgumentException::class);
        $history->between('2026-09-22T00:00:00Z');
    }

    public function test_every_availability_case(): void
    {
        $client = $this->client();
        $item = static fn(Hotel $hotel, string $cn) => $client->hotel($hotel)->furni()->item($cn)->market()->history()->resolution(HistoryResolution::Hourly);

        $stale = $item(Hotel::FR, 'throne')->get();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::BucketsNotClosed, 24], [$stale->meta()->availability->state, $stale->meta()->availability->reasonCode, count($stale)], 'stale still serves its points');

        $daily = $client->hotel(Hotel::NL)->furni()->item('chair_norja')->market()->history()->resolution(HistoryResolution::Daily);
        $empty = $daily->page();
        self::assertSame([Emptiness::KnownEmpty, AvailabilityReason::NoActivityInWindow], [$empty->emptiness(), $empty->meta()->availability->reasonCode], 'daily only');
        self::assertSame([0, HistoryResolution::Daily], [count($daily->get()), $daily->get()->resolution]);

        $default = $client->hotel(Hotel::FR)->furni()->item('throne')->market()->history()->get();
        self::assertSame(HistoryResolution::Hourly, $default->resolution, 'without resolution() the SDK asks for hourly: the server default is daily, the SDK keeps hourly');

        foreach ([
            'hourly not held' => [static fn() => $item(Hotel::TR, 'throne')->get(), AvailabilityReason::HourlyNotCollected],
            'item not observed' => [static fn() => $item(Hotel::NL, 'hc_chr')->get(), AvailabilityReason::HourlyNotObserved],
            'no hourly points is never known_empty' => [static fn() => $item(Hotel::NL, 'chair_norja')->page(), AvailabilityReason::HourlyNotObserved],
            'daily, on the one hotel with no daily point yet' => [static fn() => $client->hotel(Hotel::TR)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Daily)->page(), AvailabilityReason::DailyNotCollected],
        ] as $case => [$call, $reason]) {
            try {
                $call();
                self::fail("{$case}: no data");
            } catch (DataUnavailableException $e) {
                self::assertSame([AvailabilityState::NotCollected, $reason], [$e->availability()?->state, $e->availability()?->reasonCode], $case);
            }
        }
    }

    public function test_a_daily_point_once_served_reads_as_the_contract_describes_it(): void
    {
        // The schema 04 example's two daily points.
        $body = ['data' => ['furni' => ['kind' => 'furni', 'id' => 'throne', 'name' => 'Troon'], 'hotel' => 'nl', 'resolution' => 'daily', 'points' => [
            ['bucket' => '2025-12-30', 'average_price' => 41000, 'sold_count' => 3, 'credit_volume' => 123000, 'open_offers' => 4, 'source' => 'habboapi.site', 'credit' => 'Collected by QDave, habboapi.site'],
            ['bucket' => '2026-09-15', 'average_price' => 42000, 'sold_count' => 2, 'credit_volume' => 84000, 'open_offers' => 3, 'source' => 'furni.info', 'credit' => null],
        ]], 'meta' => \Furni\Testing\MockResponse::meta(['hotel' => 'nl', 'page' => ['count' => 2, 'limit' => 400, 'next_cursor' => null]])];
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => \Furni\Testing\MockResponse::json(200, $body)));

        $daily = $client->hotel(Hotel::NL)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Daily)->get();

        self::assertSame(HistoryResolution::Daily, $daily->resolution);
        [$archived, $own] = $daily->points;
        self::assertSame(['2025-12-30T00:00:00+00:00', 41000, 3, 123000, 4, HistorySource::HabboapiSite, 'Collected by QDave, habboapi.site'], [$archived->bucket->format('c'), $archived->averagePrice, $archived->soldCount, $archived->creditVolume, $archived->openOffers, $archived->source, $archived->credit]);
        self::assertSame([null, null, null, HistorySource::FurniInfo, null], [$own->minPrice, $own->maxPrice, $own->samples, $own->source, $own->credit], 'no hourly fields on a day; our own point carries furni.info and no credit');
    }

    public function test_the_fixtures_serve_daily_points_for_a_normal_hotel_and_none_for_tr(): void
    {
        $client = Furni::client('test-key', transport: new MockTransport(static fn(Request $r) => MarketFixtures::history('throne', MockTransport::queryOf($r))));

        $nl = $client->hotel(Hotel::NL)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Daily)->get();
        self::assertSame([HistoryResolution::Daily, 29], [$nl->resolution, count($nl->points)], 'throne on NL has daily points');

        try {
            $client->hotel(Hotel::TR)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Daily)->get();
            self::fail('TR has no daily point yet');
        } catch (DataUnavailableException $e) {
            self::assertSame([AvailabilityReason::DailyNotCollected, 'No daily point is served for this hotel yet.'], [$e->availability()?->reasonCode, $e->availability()?->detail]);
        }
    }

    public function test_the_daily_fixture_carries_source_credit_and_a_missing_day(): void
    {
        $client = Furni::client('test-key', transport: new MockTransport(static fn(Request $r) => MarketFixtures::history(MarketFixtures::DAILY_ITEM, ['hotel' => 'nl', 'resolution' => 'daily'])));

        $daily = $client->hotel(Hotel::NL)->furni()->item(MarketFixtures::DAILY_ITEM)->market()->history()->resolution(HistoryResolution::Daily)->get();

        $days = array_map(static fn($p): string => $p->bucket->format('Y-m-d'), $daily->points);
        self::assertCount(29, $daily->points);
        self::assertNotContains('2026-09-04', $days, 'a day without sales has no point');
        $bySource = array_count_values(array_map(static fn($p): string => $p->source->value, $daily->points));
        self::assertSame([8, 21], [$bySource['habboapi.site'], $bySource['furni.info']]);
        $credited = array_filter($daily->points, static fn($p): bool => $p->credit === MarketFixtures::DAILY_CREDIT);
        self::assertCount(7, $credited);
        $uncredited = array_values(array_filter($daily->points, static fn($p): bool => $p->source === HistorySource::HabboapiSite && $p->credit === null));
        self::assertSame(['2026-09-01'], array_map(static fn($p): string => $p->bucket->format('Y-m-d'), $uncredited));
        self::assertSame([], $daily->meta()->credits, 'credit is per row on daily history; meta.credits is for the figures that aggregate them');
    }

    public function test_the_errors(): void
    {
        $client = $this->client();
        try {
            $client->hotel(Hotel::NL)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Hourly)->between('2026-05-01')->get();
            self::fail('hourly is the last 90 days');
        } catch (InvalidParameterException $e) {
            self::assertSame('from', $e->param());
        }
        try {
            $client->hotel(Hotel::NL)->furni()->item('fixture_nosuch')->market()->history()->resolution(HistoryResolution::Hourly)->get();
            self::fail('unknown item');
        } catch (NotFoundException) {
        }
        $sent = count($this->transport->sent());
        try {
            $client->furni()->item('throne')->market()->history()->get();
            self::fail('a hotel is required');
        } catch (HotelContextRequiredException) {
        }
        self::assertCount($sent, $this->transport->sent(), 'refused before any request');

        $this->expectException(\InvalidArgumentException::class);
        $client->hotel(Hotel::NL)->furni()->item('throne')->market()->history()->resolution(HistoryResolution::Unrecognized);
    }
}
