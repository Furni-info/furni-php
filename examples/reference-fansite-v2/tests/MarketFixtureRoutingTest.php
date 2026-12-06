<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Data\Market\PriceRow;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\PriceState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Results\Market\Watermark;
use Furni\Testing\MarketFixtures;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/**
 * Fixture mode's market: the site's sample API hands market requests to the SDK's MarketFixtures,
 * and answers "unavailable" (never another hotel's or item's data) where those have no sample.
 */
final class MarketFixtureRoutingTest extends TestCase
{
    private static function client(): Client
    {
        $noRetries = Profile::interactive()->with(transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0);

        return Furni::client('fixture-mode', transport: FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json'), profile: $noRetries);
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

    public function test_hotel_prices_come_from_the_sdk_fixtures(): void
    {
        $client = self::client();

        $page = $client->hotel(Hotel::NL)->market()->prices()->page();
        self::assertSame([PriceState::Priced, PriceState::NoOffers, PriceState::Unknown, PriceState::Expired], $page->map(static fn(PriceRow $r): PriceState => $r->head->state));
        self::assertSame(MarketFixtures::DELTA_W0, Watermark::fromPage($page)->toString(), 'a page’s first watermark starts the delta sequence');

        self::assertSame(AvailabilityReason::PriceHeadStale, $client->hotel(Hotel::FR)->market()->prices()->page()->meta()->availability->reasonCode);
    }

    public function test_watch_polls_follow_the_delta_sequence(): void
    {
        $prices = self::client()->hotel(Hotel::NL)->market()->prices();

        $delta = $prices->watch(MarketFixtures::DELTA_W0)->poll();
        self::assertSame(['rare_parasol', 'sofa_silo', 'throne'], self::names($delta));
        self::assertSame(MarketFixtures::DELTA_W1, $delta->watermark->toString());
        self::assertSame(['chair_norja'], self::names($prices->watch($delta->watermark)->expired()), 'an expiry is found only by asking for expired heads');
    }

    public function test_an_items_market_book_and_serials(): void
    {
        $client = self::client();
        $nl = $client->hotel(Hotel::NL);

        self::assertCount(3, $client->furni()->item('throne')->market()->get());
        self::assertTrue($nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->get()->limitedEdition);
        self::assertCount(2, $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->get());
        self::assertTrue($client->furni()->item('hc_chr')->market()->get()->isEmpty(), 'never priced');
    }

    public function test_an_ordinary_items_book_is_not_collected_yet(): void
    {
        $nl = self::client()->hotel(Hotel::NL);
        foreach ([static fn() => $nl->market()->offers()->filter(ltd: false)->page(), static fn() => $nl->furni()->item('hc_chr')->market()->offers()->get()] as $call) {
            try {
                $call();
                self::fail('grouped entries are not collected');
            } catch (DataUnavailableException $e) {
                self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $e->availability()?->reasonCode);
            }
        }
    }

    public function test_the_market_log_answers_every_hotel_with_its_own_state(): void
    {
        $client = self::client();
        self::assertNotEmpty($client->hotel(Hotel::NL)->market()->events()->page()->toArray());
        self::assertSame(AvailabilityReason::EventFeedLagging, $client->hotel(Hotel::FR)->market()->events()->page()->meta()->availability->reasonCode);
        self::assertFalse($client->hotel(Hotel::ES)->market()->events()->page()->meta()->availability->complete);
        try {
            $client->hotel(Hotel::FI)->market()->events()->page();
            self::fail('FI keeps no market log: data null');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityReason::EventFeedNotCollected, $e->availability()?->reasonCode);
        }
        self::assertCount(2, $client->hotel(Hotel::NL)->furni()->item('throne')->market()->events()->page());
    }

    public function test_an_item_that_exists_nowhere_is_not_found(): void
    {
        $this->expectException(\Furni\Exceptions\NotFoundException::class);

        self::client()->furni()->item('no_such_item')->market()->get();
    }

    /** @return iterable<string, array{\Closure(Client): mixed}> */
    public static function withoutSamples(): iterable
    {
        yield 'a hotel without a prices sample' => [static fn(Client $c): mixed => $c->hotel(Hotel::COM)->market()->prices()->page()];
        yield 'a sample item without a market sample' => [static fn(Client $c): mixed => $c->furni()->item('sample_partial_chair')->market()->get()];
        yield 'an item book on another hotel' => [static fn(Client $c): mixed => $c->hotel(Hotel::FI)->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->get()];
        yield 'serials on another hotel' => [static fn(Client $c): mixed => $c->hotel(Hotel::DE)->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->get()];
        yield 'the outage scenario' => [static fn(Client $c): mixed => $c->furni()->item('sample_outage')->market()->get()];
        yield 'the half-loading item’s book' => [static fn(Client $c): mixed => $c->hotel(Hotel::NL)->furni()->item('sample_partial_chair')->market()->offers()->get()];
    }

    /** @param \Closure(Client): mixed $call */
    #[\PHPUnit\Framework\Attributes\DataProvider('withoutSamples')]
    public function test_what_has_no_sample_is_unavailable_never_someone_elses_data(\Closure $call): void
    {
        $this->expectException(TemporarilyUnavailableException::class);

        $call(self::client());
    }
}
