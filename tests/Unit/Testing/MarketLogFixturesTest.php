<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use Furni\Enums\MarketEventType;
use Furni\Enums\MoveDirection;
use Furni\Enums\MoverWindow;
use Furni\Enums\TimingBasis;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelContext;
use Furni\Results\Market\Watermark;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockTransport;
use Furni\Testing\StatsFixtures;
use PHPUnit\Framework\TestCase;

/** The S8a fixtures through the SDK's real query path: the market log (MarketFixtures) and the movers (StatsFixtures). */
final class MarketLogFixturesTest extends TestCase
{
    private function market(Hotel $hotel = Hotel::NL): HotelContext
    {
        return Furni::client('test-key', transport: MarketFixtures::transport())->hotel($hotel);
    }

    private function stats(Hotel $hotel = Hotel::NL): HotelContext
    {
        return Furni::client('test-key', transport: StatsFixtures::transport())->hotel($hotel);
    }

    public function test_every_type_its_sides_and_timing(): void
    {
        $log = $this->market()->market()->events()->take(20)->list()->toArray();
        $types = array_map(static fn($e): MarketEventType => $e->type, $log);
        foreach (MarketEventType::cases() as $type) {
            if ($type !== MarketEventType::Unrecognized) {
                self::assertContains($type, $types, "{$type->value} appears");
            }
        }
        $of = static function (MarketEventType $type) use ($log): \Furni\Data\Market\MarketEvent {
            foreach ($log as $e) {
                if ($e->type === $type) {
                    return $e;
                }
            }
            self::fail("no {$type->value} event");
        };
        self::assertSame([400, 380], [$of(MarketEventType::PriceDropped)->before?->currentPrice, $of(MarketEventType::PriceDropped)->after?->currentPrice]);
        self::assertSame([2, 5], [$of(MarketEventType::Listed)->before?->openOffers, $of(MarketEventType::Listed)->after?->openOffers]);
        self::assertSame([null, 1], [$of(MarketEventType::Appeared)->before, $of(MarketEventType::Appeared)->after?->openOffers]);
        self::assertSame([1, null], [$of(MarketEventType::Disappeared)->before?->openOffers, $of(MarketEventType::Disappeared)->after]);
        self::assertSame([399, 720, null], [$of(MarketEventType::OfferVanished)->listing?->serial, $of(MarketEventType::OfferVanished)->listing?->serialOf, $of(MarketEventType::OfferVanished)->after], 'the other side is null');
        self::assertSame([213, null], [$of(MarketEventType::OfferListed)->listing?->serial, $of(MarketEventType::OfferListed)->listing?->serialOf], 'series size unpublished');
        self::assertSame(TimingBasis::SweepDiff, $of(MarketEventType::OfferVanished)->timing->basis);
        self::assertSame(['04:05', '09:40'], [$of(MarketEventType::PriceRose)->timing->earliest?->format('H:i'), $of(MarketEventType::PriceRose)->timing->latest->format('H:i')], 'a wide scrape_diff window: hours');
        self::assertNull($log[count($log) - 1]->timing->earliest, 'an item\'s first scrape_diff event has no earliest');
    }

    public function test_filters_pages_and_the_catch_up(): void
    {
        $events = $this->market()->market()->events();
        self::assertSame([MarketEventType::OfferListed], array_map(static fn($e): MarketEventType => $e->type, $events->types(MarketEventType::OfferListed)->page()->toArray()));
        self::assertSame(['throne'], array_values(array_unique(array_map(static fn($e): string => $e->subject->id, $events->filter(classname: 'throne')->page()->toArray()))));
        self::assertCount(3, $events->between('2026-09-17T06:00:00Z', '2026-09-17T09:40:00Z')->page(), 'since inclusive, until exclusive');
        $first = $events->page();
        self::assertSame([5, 'o5'], [count($first), $first->nextCursor]);
        self::assertCount(4, $events->page(cursor: 'o5'));

        $delta = $events->watch(Watermark::fromString(MarketFixtures::LOG_W0))->poll();
        self::assertSame(['01J8EZ3AAAAAAAAAAAAAAAAAAA', '01J8F0BAAAAAAAAAAAAAAAAAAA'], array_map(static fn($e): string => $e->id, $delta->events), 'the head\'s newest again (the overlap), then the new one');
    }

    public function test_the_log_states_per_hotel(): void
    {
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::EventFeedLagging], [$this->market(Hotel::FR)->market()->events()->page()->meta()->availability->state, $this->market(Hotel::FR)->market()->events()->page()->meta()->availability->reasonCode]);
        self::assertSame([false, AvailabilityReason::UnresolvedListingsOmitted], [$this->market(Hotel::DE)->market()->events()->page()->meta()->availability->complete, $this->market(Hotel::DE)->market()->events()->page()->meta()->availability->reasonCode]);
        self::assertSame([false, AvailabilityReason::EventFeedNotCollected], [$this->market(Hotel::ES)->market()->events()->page()->meta()->availability->complete, $this->market(Hotel::ES)->market()->events()->page()->meta()->availability->reasonCode]);
        self::assertSame(Emptiness::KnownEmpty, $this->market()->market()->events()->since('2026-09-18T00:00:00Z')->page()->emptiness());
        try {
            $this->market(Hotel::FI)->market()->events()->page();
            self::fail('FI holds no log');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::EventFeedNotCollected, $e->availability()?->reasonCode);
        }

        $unknown = Furni::client('k', transport: (new MockTransport())->push(MarketFixtures::eventsWithUnrecognizedType()))->hotel(Hotel::NL)->market()->events()->first();
        self::assertSame(MarketEventType::Unrecognized, $unknown?->type);
    }

    public function test_one_items_log(): void
    {
        $throne = $this->market()->furni()->item('throne')->market()->events()->page();
        self::assertSame([MarketEventType::OfferListed, MarketEventType::PriceDropped], array_map(static fn($e): MarketEventType => $e->type, $throne->toArray()));
        self::assertSame(Emptiness::KnownEmpty, $this->market()->furni()->item(MarketFixtures::QUIET)->market()->events()->page()->emptiness());
        $this->expectException(NotFoundException::class);
        $this->market()->furni()->item('fixture_nosuch')->market()->events()->page();
    }

    public function test_movers(): void
    {
        $movers = $this->stats()->market()->movers();
        $day = $movers->take(10)->list();
        self::assertSame([5, null], [count($day), $day->first()?->soldCountWindow]);
        self::assertStringContainsString('min_sold is not applied', (string) $day->meta()->population?->note);
        self::assertSame('o3', $movers->page()->nextCursor);
        self::assertSame([0.85, 14], [$movers->filter(window: MoverWindow::Days7)->first()?->change, $movers->filter(window: MoverWindow::Days7)->first()?->soldCountWindow]);
        self::assertSame([-0.4, MoveDirection::Down], [$movers->filter(direction: MoveDirection::Down)->first()?->change, $movers->filter(direction: MoveDirection::Down)->first()?->direction]);
        self::assertCount(2, $movers->filter(window: MoverWindow::Days7)->take(10)->list(), 'the server\'s min_sold 3 drops a 2-sale mover');
        $closed = $movers->filter(window: MoverWindow::Days7)->first();
        self::assertSame(['2026-09-10', '2026-09-16'], [$closed?->fromDay?->format('Y-m-d'), $closed?->toDay?->format('Y-m-d')], '7d and 30d: the closed days the two prices average');
        self::assertSame([null, null], [$day->first()?->fromDay, $day->first()?->toDay], '24h: the start-of-window price and the current price, so no days');
        self::assertSame(['rare_parasol'], array_map(static fn($m): string => $m->furni->id, $movers->filter(minPrice: 500)->take(10)->list()->toArray()), 'min_price on the starting price');
        self::assertSame(Emptiness::KnownEmpty, $movers->filter(window: MoverWindow::Days7, minSold: 100)->page()->emptiness());
        self::assertNotNull($day->first()?->freshness->asOf);
        try {
            $this->stats(Hotel::FI)->market()->movers()->filter(window: MoverWindow::Days30)->page();
            self::fail('FI has no 30-day window yet');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::WindowNotCollected, $e->availability()?->reasonCode);
        }
    }
}
