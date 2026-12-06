<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Market;

use DateTimeImmutable;
use Furni\Client;
use Furni\Data\Market\GroupEntry;
use Furni\Data\Market\ListingEntry;
use Furni\Data\Market\PriceRow;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\AvailabilityState;
use Furni\Enums\FurniType;
use Furni\Enums\PriceState;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\HotelContextRequiredException;
use Furni\Exceptions\InvalidParameterException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\ItemOfferSort;
use Furni\LtdSort;
use Furni\OfferSort;
use Furni\PriceSort;
use Furni\Profile;
use Furni\SerialSort;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The six Live Market operations through their public entry points: the request each terminal
 * sends, hotel semantics, local validation before any request, hydration of every fixture shape,
 * and the availability states (not_collected, complete: false, stale, known_empty).
 */
final class MarketQueriesTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../../Fixtures';

    private MockTransport $transport;

    /**
     * A client answering from tests/Fixtures by path and query, ignoring `limit` (so `get()` at
     * the maximum page size finds the same file as `page()`).
     *
     * @param (callable(Request): \Furni\Http\Response)|null $handler
     */
    private function client(?callable $handler = null): Client
    {
        $fixtures = MockTransport::fixtures(self::FIXTURES);
        $this->transport = new MockTransport($handler ?? static function (Request $request) use ($fixtures): \Furni\Http\Response {
            $exact = $fixtures->send($request);
            if ($exact->status !== 404) {
                return $exact;
            }
            parse_str((string) parse_url($request->url, PHP_URL_QUERY), $query);
            $base = strtok($request->url, '?');
            // Then without `limit`, then with only the hotel and cursor (the fixture's own name).
            foreach ([array_diff_key($query, ['limit' => 0]), array_intersect_key($query, ['cursor' => 0, 'hotel' => 0])] as $narrowed) {
                ksort($narrowed);
                $answer = $fixtures->send(new Request($request->method, $base.($narrowed === [] ? '' : '?'.http_build_query($narrowed)), $request->headers, $request->operation));
                if ($answer->status !== 404) {
                    return $answer;
                }
            }

            return $exact;
        });
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0, unavailableRetries: 0, rateLimitRetries: 0));
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: ?string} path, decoded query and operation of the last request
     *
     * @phpstan-impure
     */
    private function sent(): array
    {
        $r = $this->transport->lastRequest() ?? self::fail('No request was sent.');

        return [(string) parse_url($r->url, PHP_URL_PATH), MockTransport::queryOf($r), $r->operation];
    }

    /** A client answering every request with one empty page (`data` as given), to read what was sent. */
    private function echoing(mixed $data = []): Client
    {
        return $this->client(static fn(): \Furni\Http\Response => MockResponse::envelope($data, MockResponse::meta(['page' => ['count' => 0, 'limit' => 1, 'next_cursor' => null], 'availability' => ['state' => 'known_empty']])));
    }

    public function test_building_the_market_makes_no_request(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL);

        $nl->market()->prices()->filter(state: PriceState::Priced)->sortBy(PriceSort::AsOfDesc)->take(5);
        $nl->market()->offers()->filter(ltd: true)->sortBy(OfferSort::Price);
        $nl->market()->ltd()->filter(openOnly: true);
        $nl->furni()->item('throne')->market()->offers()->sortBy(ItemOfferSort::Price);
        $serials = $nl->furni()->item('throne')->market()->serials();

        self::assertSame(0, $this->transport->sentCount());
        self::assertSame(['furni.market.serials', ['hotel' => Hotel::NL, 'limit' => 1000]], [$serials->plan()->root->operation->id, $serials->plan()->root->query], 'planned without I/O');
        self::assertFalse((new \ReflectionClass(Client::class))->hasMethod('market'), 'the market is hotel-native: only a hotel context has it');
        self::assertSame(Hotel::NL, $nl->market()->hotel);
    }

    public function test_prices_hydrate_each_state_from_the_hotel_path(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->market()->prices()->page();

        self::assertSame(['/v1/hotels/nl/market/prices', [], 'market.prices'], $this->sent(), 'the hotel is the path segment, never a query parameter');
        self::assertSame([PriceState::Priced, PriceState::NoOffers, PriceState::Unknown, PriceState::Expired], $page->map(static fn(PriceRow $r): PriceState => $r->head->state));
        self::assertSame(13236, $page->total);
        self::assertSame('cHJpY2VzMg', $page->nextCursor);
        self::assertTrue($page->meta()->availability->isAvailable());
        self::assertSame('2026-09-28T10:11:02+00:00', $page->meta()->freshness->asOf->format(DATE_ATOM), 'the newest row\'s stamp');
    }

    public function test_a_stale_price_table_is_still_served(): void
    {
        $page = $this->client()->hotel(Hotel::FR)->market()->prices()->page();

        self::assertSame(AvailabilityState::Stale, $page->meta()->availability->state);
        self::assertSame(AvailabilityReason::PriceHeadStale, $page->meta()->availability->reasonCode);
        self::assertSame(395, $page->first()?->head->currentPrice, 'stale is hotel-level; the rows are data');
    }

    public function test_every_price_filter_reaches_the_wire(): void
    {
        $this->echoing()->hotel(Hotel::NL)->market()->prices()->filter(
            state: PriceState::Expired,
            category: 'chair',
            line: 'rare',
            type: FurniType::Badge,
            tradeable: true,
            ltd: false,
            minPrice: 10,
            maxPrice: 500,
            changedSince: new DateTimeImmutable('2026-09-28T12:11:02+02:00'),
        )->sortBy(PriceSort::CurrentPriceDesc)->page(limit: 1000);

        self::assertSame(['/v1/hotels/nl/market/prices', [
            'category' => 'chair', 'changed_since' => '2026-09-28T10:11:02Z', 'limit' => '1000', 'line' => 'rare', 'ltd' => 'false',
            'max_price' => '500', 'min_price' => '10', 'sort' => '-current_price', 'state' => 'expired', 'tradeable' => 'true', 'type' => 'badge',
        ], 'market.prices'], $this->sent());
    }

    public function test_market_modifiers_are_validated_where_they_are_written(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);
        $refused = [
            'an unrecognized state' => static fn() => $nl->market()->prices()->filter(state: PriceState::Unrecognized),
            'an undocumented state' => static fn() => $nl->market()->prices()->filter(state: 'delisted'),
            'sorting by remaining lifetime' => static fn() => $nl->market()->offers()->sortBy('time_left_s'),
            'a serial without its item' => static fn() => $nl->market()->offers()->filter(serial: 399),
            'a book page over the cap' => static fn() => $nl->market()->offers()->page(limit: 1001),
            'an ltd page over the cap' => static fn() => $nl->market()->ltd()->page(limit: 201),
            'an undocumented ltd sort' => static fn() => $nl->market()->ltd()->sortBy('-cheapest_open'),
            'an item book page over the cap' => static fn() => $nl->furni()->item('throne')->market()->offers()->page(limit: 501),
            'an undocumented serial sort' => static fn() => $nl->furni()->item('throne')->market()->serials()->sortBy('-serial'),
        ];
        foreach ($refused as $case => $call) {
            try {
                $call();
                self::fail("{$case} was accepted");
            } catch (InvalidArgumentException) {
                // refused before any I/O
            }
        }

        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_the_book_serves_both_kinds(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->market()->offers()->page(limit: 2);

        [$group, $listing] = $page->toArray();
        self::assertInstanceOf(GroupEntry::class, $group);
        self::assertInstanceOf(ListingEntry::class, $listing);
        self::assertSame(['3f9c2a7e1b0d4c5a8e6f7a9b2c3d4e5f', '918175534'], [$group->id, $listing->id]);
        self::assertTrue($page->hasMore);
    }

    public function test_every_book_filter_reaches_the_wire(): void
    {
        $this->echoing()->hotel(Hotel::NL)->market()->offers()->filter(
            classname: 'wf_ltdproto_act_toggle_state',
            ltd: true,
            serial: 399,
            minPrice: 10,
            maxPrice: 500,
            listedSince: new DateTimeImmutable('2026-09-01T00:00:00Z'),
        )->sortBy(OfferSort::FirstSeenDesc)->page();

        self::assertSame(['/v1/hotels/nl/market/offers', [
            'classname' => 'wf_ltdproto_act_toggle_state', 'listed_since' => '2026-09-01T00:00:00Z', 'ltd' => 'true',
            'max_price' => '500', 'min_price' => '10', 'serial' => '399', 'sort' => '-first_seen_at',
        ], 'market.offers'], $this->sent());
    }

    public function test_grouped_entries_not_collected_yet(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        try {
            $nl->market()->offers()->filter(ltd: false)->page();
            self::fail('a not_collected book served data');
        } catch (DataUnavailableException $e) {
            self::assertSame(AvailabilityState::NotCollected, $e->availability()?->state);
            self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $e->availability()->reasonCode);
        }

        $listings = $nl->market()->offers()->page(limit: 1);
        self::assertFalse($listings->meta()->availability->complete, 'listings are served, and say the groups are missing');
        self::assertSame(AvailabilityReason::GroupedEntriesNotCollected, $listings->meta()->availability->completenessReason);
        self::assertInstanceOf(ListingEntry::class, $listings->first());
    }

    public function test_a_stale_book_that_is_also_incomplete(): void
    {
        $page = $this->client()->hotel(Hotel::DE)->market()->offers()->page();
        $availability = $page->meta()->availability;

        self::assertSame(AvailabilityState::Stale, $availability->state);
        self::assertSame(AvailabilityReason::SweepOverdue, $availability->reasonCode);
        self::assertFalse($availability->complete);
        self::assertSame(AvailabilityReason::UnresolvedListingsOmitted, $availability->completenessReason, 'the slug from detail');
        self::assertCount(1, $page);
    }

    public function test_the_ltd_registry(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->market()->ltd()->page();

        self::assertSame(['/v1/hotels/nl/market/ltd', [], 'market.ltd'], $this->sent());
        self::assertSame('wf_ltdproto_act_toggle_state', $page->first()?->classname());
        self::assertSame('2026-09-16', $page->meta()->coverage?->since?->format('Y-m-d'), 'serial tracking began here');

        $this->echoing()->hotel(Hotel::NL)->market()->ltd()->filter(classname: 'wf_ltdproto_act_toggle_state', openOnly: true)->sortBy(LtdSort::CheapestOpen)->page(limit: 200);
        self::assertSame(['/v1/hotels/nl/market/ltd', ['classname' => 'wf_ltdproto_act_toggle_state', 'limit' => '200', 'open_only' => 'true', 'sort' => 'cheapest_open'], 'market.ltd'], $this->sent());
    }

    public function test_an_items_heads_across_hotels(): void
    {
        $client = $this->client();

        $market = $client->furni()->item('throne')->market()->get();
        self::assertSame(['/v1/furni/throne/market', [], 'furni.market'], $this->sent(), 'from the client: every hotel');
        self::assertSame([Hotel::NL, Hotel::COM, Hotel::FI], array_map(static fn($h) => $h->hotel, $market->hotels));
        self::assertSame(PriceState::NoOffers, $market->on(Hotel::FI)?->state);
        self::assertNull($market->on(Hotel::DE), 'never priced there: absent, not a head of nulls');

        self::assertSame(PriceState::Priced, $market->head(Hotel::COM)?->state, 'head(Hotel) reads an all-hotels answer');
        self::assertNull($market->head(Hotel::DE));
        try {
            $market->head();
            self::fail('an all-hotels answer has no single head');
        } catch (\LogicException $e) {
            self::assertStringContainsString('head(Hotel::NL)', $e->getMessage(), 'the message says how to ask');
        }

        $nlOnly = $client->hotel(Hotel::NL)->furni()->item('throne')->market()->get();
        self::assertSame(['/v1/furni/throne/market', ['hotel' => 'nl'], 'furni.market'], $this->sent(), 'a hotel context filters');
        self::assertSame(380, $nlOnly->head()?->currentPrice);
        self::assertSame(380, $nlOnly->head(Hotel::NL)?->currentPrice);

        $never = $client->furni()->item('hc_chr')->market()->get();
        self::assertTrue($never->isEmpty());
        self::assertSame(AvailabilityReason::ItemNeverPriced, $never->meta()->availability->reasonCode);

        $this->expectException(\LogicException::class);
        $nlOnly->head(Hotel::COM);   // not fetched: null would claim "never priced"
    }

    public function test_an_items_book(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $ltd = $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->offers()->sortBy(ItemOfferSort::Serial)->get();
        self::assertSame(['/v1/furni/wf_ltdproto_act_toggle_state/market/offers', ['hotel' => 'nl', 'limit' => '500', 'sort' => 'serial'], 'furni.market.offers'], $this->sent());
        self::assertTrue($ltd->limitedEdition);
        self::assertSame([720, 1, 46], [$ltd->serialOf, $ltd->offerCount, $ltd->cheapest]);
        self::assertInstanceOf(ListingEntry::class, $ltd->offers[0]);

        $ordinary = $nl->furni()->item('throne')->market()->offers()->get();
        self::assertFalse($ordinary->limitedEdition);
        self::assertNull($ordinary->serialOf);
        self::assertSame(12, $ordinary->offerCount);
        self::assertInstanceOf(GroupEntry::class, $ordinary->offers[0]);
    }

    public function test_a_historical_group_count_leaves_the_item_count_null(): void
    {
        $book = $this->client()->hotel(Hotel::COM)->furni()->item('throne')->market()->offers()->get();

        self::assertNull($book->offerCount, 'never summed from a count that is not current');
        self::assertSame(410, $book->cheapest);
        self::assertSame([true, false], array_map(static fn($e): bool => $e instanceof GroupEntry && $e->countIsCurrent(), $book->offers));
    }

    public function test_an_ordinary_items_book_before_groups_are_held(): void
    {
        $this->expectException(DataUnavailableException::class);
        $this->client()->hotel(Hotel::NL)->furni()->item('rare_parasol')->market()->offers()->get();
    }

    public function test_per_hotel_market_views_need_a_hotel_context(): void
    {
        $client = $this->client();
        foreach ([
            'offers' => static fn() => $client->furni()->item('throne')->market()->offers()->get(),
            'serials' => static fn() => $client->furni()->item('throne')->market()->serials()->page(),
        ] as $view => $call) {
            try {
                $call();
                self::fail("{$view} ran without a hotel");
            } catch (HotelContextRequiredException) {
                // refused at the terminal, before any request
            }
        }

        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_sorting_a_group_book_by_serial_is_the_servers_400(): void
    {
        $client = $this->client(static fn(): \Furni\Http\Response => MockResponse::problem(400, 'invalid-parameter', 'This item has no serials; serial is not sortable.', ['param' => 'sort']));

        try {
            $client->hotel(Hotel::NL)->furni()->item('throne')->market()->offers()->sortBy(ItemOfferSort::Serial)->get();
            self::fail('accepted');
        } catch (InvalidParameterException $e) {
            self::assertSame('sort', $e->param());
        }
    }

    public function test_serial_sightings(): void
    {
        $nl = $this->client()->hotel(Hotel::NL);

        $history = $nl->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->get();
        self::assertSame([720, 268, 3], [$history->serialOf, $history->distinctSerialsSeen, count($history)], 'both pages');
        self::assertSame(['/v1/furni/wf_ltdproto_act_toggle_state/market/serials', ['cursor' => 'c2VyaWFsczI', 'hotel' => 'nl', 'limit' => '1000'], 'furni.market.serials'], $this->sent(), 'the cursor followed at the maximum size');

        $none = $nl->furni()->item('throne')->market()->serials()->get();
        self::assertTrue($none->isEmpty());
        self::assertSame(AvailabilityState::KnownEmpty, $none->meta()->availability->state);
        self::assertSame(AvailabilityReason::NotLimitedEdition, $none->meta()->availability->reasonCode);

        $this->echoing(['furni' => ['kind' => 'furni', 'id' => 'wf_ltdproto_act_toggle_state'], 'hotel' => 'nl', 'serial_of' => 720, 'distinct_serials_seen' => 0, 'sightings' => []])->hotel(Hotel::NL)->furni()->item('wf_ltdproto_act_toggle_state')->market()->serials()->filter(serial: 12, open: false)->sortBy(SerialSort::LastSeenDesc)->page(limit: 1000);
        self::assertSame(['/v1/furni/wf_ltdproto_act_toggle_state/market/serials', ['hotel' => 'nl', 'limit' => '1000', 'open' => 'false', 'serial' => '12', 'sort' => '-last_seen_at'], 'furni.market.serials'], $this->sent());
    }
}
