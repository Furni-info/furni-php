<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Testing;

use Furni\Client;
use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Data\Market\PriceRow;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PriceState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * `Furni\Testing\MarketFixtures` through the SDK's real query path, as a fansite uses it.
 */
final class MarketFixturesTest extends TestCase
{
    private static function client(MockTransport $transport): Client
    {
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    /**
     * @param iterable<PriceRow> $rows
     *
     * @return list<string>
     */
    private static function names(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = $row->classname();
        }

        return $out;
    }

    public function test_the_market_transport_serves_every_view(): void
    {
        $client = self::client(MarketFixtures::transport());
        $nl = $client->hotel(Hotel::NL);

        self::assertSame([PriceState::Priced, PriceState::NoOffers, PriceState::Unknown, PriceState::Expired], $nl->market()->prices()->page()->map(static fn(PriceRow $r): PriceState => $r->head->state));
        self::assertSame(AvailabilityReason::PriceHeadStale, $client->hotel(Hotel::FR)->market()->prices()->page()->meta()->availability->reasonCode);

        [$group, $listing] = $nl->market()->offers()->page()->toArray();
        self::assertInstanceOf(GroupEntry::class, $group);
        self::assertInstanceOf(ListingEntry::class, $listing);
        self::assertContainsOnlyInstancesOf(ListingEntry::class, $nl->market()->offers()->filter(ltd: true)->page()->toArray());
        $stale = $client->hotel(Hotel::DE)->market()->offers()->page()->meta()->availability;
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::UnresolvedListingsOmitted], [$stale->state, $stale->completenessReason]);
        try {
            $nl->market()->offers()->filter(ltd: false)->page();
            self::fail('groups are not collected');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $e->availability()?->reasonCode);
        }
        try {
            $client->hotel(Hotel::TR)->market()->offers()->page();
            self::fail('the TR book is not swept');
        } catch (DataUnavailableException $e) {
            self::assertSame([AvailabilityState::NotCovered, AvailabilityReason::HotelOfferBookNotCollected], [$e->availability()?->state, $e->availability()?->reasonCode]);
        }

        self::assertSame(11, $nl->market()->ltd()->first()?->openSerials);
        self::assertCount(3, $client->furni()->item('throne')->market()->get());
        self::assertSame(380, $nl->furni()->item('throne')->market()->get()->head()?->currentPrice);
        self::assertNull($client->hotel(Hotel::DE)->furni()->item('throne')->market()->get()->head(), 'never priced on DE');
        self::assertNull($nl->furni()->item('throne')->market()->offers()->get()->offerCount, 'a historical group count is never summed');
        self::assertTrue($nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->get()->limitedEdition);
        self::assertCount(2, $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->get());
        $ltdHeads = $client->furni()->item('wf_ltdproto_act_toggle_state')->market()->get();
        self::assertSame([PriceState::Priced, PriceState::Unknown], [$ltdHeads->on(Hotel::NL)?->state, $ltdHeads->on(Hotel::COM)?->state]);
        self::assertSame(46, $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->get()->head()?->currentPrice);
        $deBook = $client->hotel(Hotel::DE)->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->get();
        self::assertSame([AvailabilityState::Stale, AvailabilityReason::SweepOverdue, AvailabilityReason::UnresolvedListingsOmitted], [$deBook->meta()->availability->state, $deBook->meta()->availability->reasonCode, $deBook->meta()->availability->completenessReason]);
        self::assertTrue($deBook->limitedEdition);
        self::assertSame(AvailabilityReason::NotLimitedEdition, $nl->furni()->item('throne')->market()->serials()->get()->meta()->availability->reasonCode);
    }

    public function test_single_answers_plug_into_a_queue(): void
    {
        $client = self::client((new MockTransport())->push(MarketFixtures::pricesWithUnrecognizedState(), MarketFixtures::unavailable()));
        $prices = $client->hotel(Hotel::NL)->market()->prices();

        self::assertSame(PriceState::Unrecognized, $prices->first()?->head->state);
        $this->expectException(TemporarilyUnavailableException::class);
        $prices->page();
    }

    public function test_the_delta_sequence(): void
    {
        $prices = self::client(MarketFixtures::deltaTransport())->hotel(Hotel::NL)->market()->prices();

        $w0 = $prices->watch()->poll();
        self::assertSame(['chair_norja', 'sofa_silo', 'throne'], self::names($w0));
        self::assertSame(MarketFixtures::DELTA_W0, $w0->watermark->toString());

        $w1 = $prices->watch($w0->watermark)->poll();
        self::assertSame(['rare_parasol', 'sofa_silo', 'throne'], self::names($w1), 'a new head, a restamp, and the overlap');
        self::assertSame(1100, $w1->rows[1]->head->currentPrice);
        self::assertNotContains('chair_norja', self::names($w1), 'its expiry kept the stamp: never in a delta');
        self::assertSame(MarketFixtures::DELTA_W1, $w1->watermark->toString());

        $expired = $prices->watch($w1->watermark)->expired();
        self::assertSame(['chair_norja'], self::names($expired));
        self::assertSame(PriceState::Expired, $expired->first()?->head->state);

        self::assertSame(['rare_parasol', 'sofa_silo'], self::names($prices->watch($w1->watermark)->poll()), 'only the overlap repeats');
    }
}
