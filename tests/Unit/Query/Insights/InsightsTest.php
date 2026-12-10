<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Insights;

use Furni\Client;
use Furni\Data\Insights\Deal;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\DealConfidence;
use Furni\Enums\DealSort;
use Furni\Enums\MoverWindow;
use Furni\Enums\VolumeBy;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\InsightFixtures;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** market.stats (/hotels/{hotel}/market/stats), insights.deals (/hotels/{hotel}/insights/deals), insights.trending (/hotels/{hotel}/insights/trending), insights.volume (/hotels/{hotel}/insights/volume): models, filters, paging and the states. */
final class InsightsTest extends TestCase
{
    private MockTransport $transport;

    private function client(): Client
    {
        $this->transport = new MockTransport(InsightFixtures::answer(...));

        return Furni::client('test-key', transport: $this->transport);
    }

    /** The URL of the latest request. */
    private function url(): string
    {
        $sent = $this->transport->sent();

        return $sent[count($sent) - 1]->url;
    }

    public function test_stats_complete_incomplete_stale_and_credits(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->market()->stats()->get();
        self::assertSame([81402, 3120544, 9876, 13588], [$nl->trades24h, $nl->creditVolume24h, $nl->openOffers, $nl->pricedItems]);
        self::assertTrue($nl->meta()->availability->complete);
        self::assertSame(['acquired_items', 13600, 0.9977], [$nl->meta()->population?->scope, $nl->meta()->population?->of, $nl->meta()->population?->share]);
        self::assertSame([], $nl->meta()->credits);
        self::assertSame('/v1/hotels/nl/market/stats', parse_url($this->url(), PHP_URL_PATH));

        $fr = $this->client()->hotel(Hotel::FR)->market()->stats()->get();
        self::assertNull($fr->openOffers, 'null until every group count was observed');
        self::assertFalse($fr->meta()->availability->complete);
        self::assertSame(AvailabilityReason::HistoryAcquisitionUnverified, $fr->meta()->availability->reasonCode);
        self::assertSame([InsightFixtures::CREDIT], $fr->meta()->credits);
        self::assertNull($fr->meta()->population?->of, 'of and share are absent until stated');
        self::assertNull($fr->meta()->population?->share);

        $de = $this->client()->hotel(Hotel::DE)->market()->stats()->get();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::StatsNotRefreshed], [$de->meta()->availability->state, $de->meta()->availability->reasonCode]);
    }

    public function test_stats_sums_with_no_data_are_null_never_zero(): void
    {
        $it = $this->client()->hotel(Hotel::IT)->market()->stats()->get();

        self::assertSame([null, null, null, null], [$it->trades24h, $it->trades7d, $it->creditVolume24h, $it->creditVolume7d]);
        self::assertFalse($it->meta()->availability->complete);
        self::assertSame(4120, $it->activeItems24h, 'the other figures are still read');
    }

    public function test_deals_default_to_medium_confidence_and_carry_the_inputs(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->market()->deals()->page();

        self::assertSame(['fixture_ruby_chair', 'rare_fixture_dragonlamp'], array_map(static fn(Deal $d): string => $d->furni->id, [...$page]), 'by discount, the low-confidence one dropped, two a page');
        $first = [...$page][0] ?? null;
        self::assertNotNull($first);
        self::assertSame([700, 1000, 0.3, 6, 9, 5, DealConfidence::Medium], [$first->currentPrice, $first->referencePrice, $first->discount, $first->soldDays30d, $first->soldCount30d, $first->openOffers, $first->confidence]);
        self::assertNotNull($page->nextCursor);
    }

    public function test_deals_filters_sort_and_paging_reach_the_wire(): void
    {
        $deals = $this->client()->hotel(Hotel::NL)->market()->deals()
            ->filter(minDiscount: 0.25, minConfidence: DealConfidence::Low, category: 'chairs', minPrice: 100, maxPrice: 5000)
            ->sortBy(DealSort::CurrentPrice);

        $page = $deals->page(limit: 2);
        parse_str((string) parse_url($this->url(), PHP_URL_QUERY), $q);
        ksort($q);
        self::assertSame(['category' => 'chairs', 'limit' => '2', 'max_price' => '5000', 'min_confidence' => 'low', 'min_discount' => '0.25', 'min_price' => '100', 'sort' => 'current_price'], $q);
        self::assertSame(['fixture_odd_lamp', 'fixture_ruby_chair'], array_map(static fn(Deal $d): string => $d->furni->id, [...$page]));

        $this->expectException(\InvalidArgumentException::class);
        $deals->sortBy('-price');
    }

    public function test_deals_known_empty_stale_and_incomplete(): void
    {
        $de = $this->client()->hotel(Hotel::DE)->market()->deals()->page();
        self::assertSame([[], AvailabilityState::KnownEmpty, AvailabilityReason::NoDealsMatch], [[...$de], $de->meta()->availability->state, $de->meta()->availability->reasonCode]);

        $es = $this->client()->hotel(Hotel::ES)->market()->deals()->page();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::InsightNotRefreshed], [$es->meta()->availability->state, $es->meta()->availability->reasonCode]);
        self::assertNotSame([], [...$es], 'stale still serves rows');

        $fr = $this->client()->hotel(Hotel::FR)->market()->deals()->page();
        self::assertFalse($fr->meta()->availability->complete);
        self::assertNull($fr->meta()->population?->share);
    }

    public function test_trending_orders_by_acceleration_and_filters_velocity(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->market()->trending();

        $page = $nl->filter(minVelocity: 2)->page(limit: 10);
        self::assertSame(['fixture_pumpkin_chair', 'fixture_snow_globe', 'fixture_ice_throne'], array_map(static fn($t): string => $t->furni->id, [...$page]));
        $rows = [...$page];
        self::assertSame([14.0, 3.5, 4.0, 120], [$rows[0]->velocity, $rows[0]->baselineVelocity, $rows[0]->acceleration, $rows[0]->currentPrice]);
        self::assertNull($rows[2]->currentPrice);
        self::assertStringContainsString('min_velocity=2', $this->url());

        $empty = $this->client()->hotel(Hotel::DE)->market()->trending()->page();
        self::assertSame(AvailabilityReason::NoTrendingItems, $empty->meta()->availability->reasonCode);
    }

    public function test_volume_window_by_and_empty(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->market()->volume();

        $byCredits = $nl->page(limit: 10);
        self::assertSame(['fixture_gold_throne', 'fixture_ruby_chair', 'fixture_pearl_sofa', 'fixture_pumpkin_chair'], array_map(static fn($v): string => $v->furni->id, [...$byCredits]), 'default: by credits');
        $top = [...$byCredits][0];
        self::assertSame([MoverWindow::Days7, 140, 588000, 0.1842], [$top->window, $top->soldCount, $top->creditVolume, $top->shareOfHotelVolume]);

        $bySales = $nl->filter(window: MoverWindow::Days30, by: VolumeBy::Sales, category: 'chairs')->page(limit: 10);
        self::assertSame('fixture_pumpkin_chair', [...$bySales][0]->furni->id);
        parse_str((string) parse_url($this->url(), PHP_URL_QUERY), $q);
        ksort($q);
        self::assertSame(['by' => 'sales', 'category' => 'chairs', 'limit' => '10', 'window' => '30d'], $q);

        $empty = $this->client()->hotel(Hotel::DE)->market()->volume()->page();
        self::assertSame(AvailabilityReason::NoVolumeInWindow, $empty->meta()->availability->reasonCode);
        $stale = $this->client()->hotel(Hotel::ES)->market()->volume()->page();
        self::assertSame(AvailabilityReason::BucketsNotClosed, $stale->meta()->availability->reasonCode);
    }

    public function test_each_query_requests_its_route_and_is_registered(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->market();
        foreach ([
            '/v1/hotels/nl/market/stats' => [static fn() => $nl->stats()->get(), 'market.stats'],
            '/v1/hotels/nl/insights/deals' => [static fn() => $nl->deals()->page(), 'insights.deals'],
            '/v1/hotels/nl/insights/trending' => [static fn() => $nl->trending()->page(), 'insights.trending'],
            '/v1/hotels/nl/insights/volume' => [static fn() => $nl->volume()->page(), 'insights.volume'],
        ] as $path => [$call, $operation]) {
            $call();
            $sent = $this->transport->sent();
            $last = $sent[count($sent) - 1];
            self::assertSame([$path, $operation], [parse_url($last->url, PHP_URL_PATH), $last->operation]);
        }
    }

    public function test_every_board_streams_and_takes(): void
    {
        $nl = $this->client()->hotel(Hotel::NL)->market();

        self::assertCount(4, [...$nl->deals()->filter(minConfidence: DealConfidence::Medium)->stream()]);
        self::assertCount(2, $nl->deals()->take(2)->list());
        self::assertSame('fixture_gold_throne', $nl->volume()->first()?->furni->id);
        self::assertSame('fixture_pumpkin_chair', $nl->trending()->first()?->furni->id);
    }
}
