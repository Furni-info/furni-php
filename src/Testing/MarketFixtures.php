<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid market answers for tests: real responses (status, headers, JSON body) that plug
 * into {@see MockTransport}, so a site's market pages run through the SDK's real query path without
 * the network. The SDK's contract suite validates every one of them against the contract,
 * so they cannot drift from what the API serves.
 *
 * ```php
 * $client = Furni::client('test-key', transport: MarketFixtures::transport());
 * $nl = $client->hotel(Hotel::NL);
 * $nl->market()->prices()->page();                         // a head in each state
 * $nl->market()->offers()->filter(ltd: false)->page();     // throws: groups not collected yet
 *
 * $client = Furni::client('test-key', transport: (new MockTransport())->push(MarketFixtures::pricesStale()));
 * ```
 *
 * Coverage: every `PriceState` (and an unrecognized one, {@see pricesWithUnrecognizedState()}, which
 * is deliberately not contract-valid); every availability the market serves (`available`, `stale`
 * `price-head-stale` and `sweep-overdue`, `complete: false` alone and with `stale`, `known_empty`,
 * `not_collected` `grouped-entries-not-collected`, `not_covered` `hotel-offer-book-not-collected`,
 * and `unavailable` as its 503); both entry kinds;
 * and a delta sequence ({@see deltaTransport()}). Values are illustrations from schema 04, never
 * claims about the live market. Every answer is NL unless its name says otherwise.
 *
 * @phpstan-type LogEvent array{id: string, type: string, hotel: string, subject: array{kind: string, id: string, name: string}, object: null, before: array<string, mixed>|null, after: array<string, mixed>|null, timing: array{detected_at: string, occurred_at: null, basis: string, earliest: string|null, latest: string}, provenance: array{kind: string, source: string}}
 */
final class MarketFixtures
{
    /** The watermark the delta scenario's first poll leaves (its as_of 10:11:02 minus 60 s). */
    public const DELTA_W0 = '2026-09-28T10:10:02Z';

    /** The watermark the delta scenario's second poll leaves (its as_of 10:12:30 minus 60 s). */
    public const DELTA_W1 = '2026-09-28T10:11:30Z';

    private const NEAR = 'public, max-age=60, s-maxage=60, stale-while-revalidate=60';

    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const SWEEP = '2026-09-28T10:08:12Z';

    private const HOTELS = ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'];

    private function __construct() {}

    // --- prices --------------------------------------------------------------------------------

    /** NL prices: one head in each state (priced, no_offers, unknown, expired), with a next page. */
    public static function prices(): Response
    {
        return self::page('market.prices', [
            self::priceRow('throne', 'Troon', 'priced', '2026-09-28T10:11:02Z', 60, price: 380, average: 385, offers: 12),
            self::priceRow('rare_fan*6', 'Zilveren Ventilator', 'no_offers', '2026-09-28T06:40:00Z', 21600, average: 1150, offers: 0),
            self::priceRow('prizetrophy3', 'Bronzen Trofee', 'unknown', '2026-09-28T09:58:31Z', 21600),
            self::priceRow('sound_machine_pro', 'Trax Machine Pro', 'expired', '2026-08-03T14:02:10Z', null),
        ], self::nearMeta('2026-09-28T10:11:02Z', ['state' => 'available'], ['count' => 4, 'limit' => 4, 'next_cursor' => 'cHJpY2VzMg', 'total' => 13236]));
    }

    /** NL prices, stale: the hotel's newest stamp is over five minutes old (`price-head-stale`). Rows are still served. */
    public static function pricesStale(): Response
    {
        return self::page(
            'market.prices',
            [self::priceRow('throne', 'Troon', 'priced', '2026-09-28T10:02:30Z', 60, price: 395, average: 401, offers: 7)],
            self::nearMeta('2026-09-28T10:02:30Z', ['state' => 'stale', 'reason' => 'price-head-stale'], ['count' => 1, 'limit' => 200, 'next_cursor' => null, 'total' => 1]),
        );
    }

    /** NL prices matching nothing (`known_empty`, `no-priced-items-match`). */
    public static function pricesEmpty(): Response
    {
        return self::page('market.prices', [], self::nearMeta('2026-09-28T10:11:02Z', ['state' => 'known_empty', 'reason' => 'no-priced-items-match'], ['count' => 0, 'limit' => 200, 'next_cursor' => null]));
    }

    /**
     * NL prices with a state this SDK does not know (`PriceState::Unrecognized`): a forward
     * compatibility case, **not** contract-valid today.
     */
    public static function pricesWithUnrecognizedState(): Response
    {
        return self::page(
            'market.prices',
            [self::priceRow('throne', 'Troon', 'delisted', '2026-09-28T10:11:02Z', 60)],
            self::nearMeta('2026-09-28T10:11:02Z', ['state' => 'available'], ['count' => 1, 'limit' => 200, 'next_cursor' => null]),
        );
    }

    // --- the book ------------------------------------------------------------------------------

    /** The NL book with both kinds: a group (an ordinary variant) and a listing (an LTD copy). */
    public static function book(): Response
    {
        return self::page('market.offers', [self::group(), self::listing()], self::warmMeta(['state' => 'available'], ['count' => 2, 'limit' => 200, 'next_cursor' => 'b2ZmZXJzMw'], self::BOOK_PROVENANCE));
    }

    /** The NL book, listings only (`filter(ltd: true)`). */
    public static function bookListings(): Response
    {
        return self::page('market.offers', [self::listing(), self::listing('918175599', 52, 12)], self::warmMeta(['state' => 'available'], ['count' => 2, 'limit' => 200, 'next_cursor' => null], self::LISTING_PROVENANCE));
    }

    /** The NL book while groups are not held yet: listings served, `complete: false` (`grouped-entries-not-collected`). */
    public static function bookListingsOnly(): Response
    {
        return self::page('market.offers', [self::listing()], self::warmMeta([
            'state' => 'available', 'complete' => false, 'reason' => 'grouped-entries-not-collected',
            'detail' => 'Grouped offers for ordinary items are not collected yet; only limited-edition listings are served.',
        ], ['count' => 1, 'limit' => 200, 'next_cursor' => null], self::LISTING_PROVENANCE));
    }

    /** `filter(ltd: false)` while groups are not held: `not_collected`, no data, no page (the SDK throws DataUnavailableException). */
    public static function bookNotCollected(): Response
    {
        return self::notCollected('market.offers', 'nl', 'Grouped offers for ordinary items are not collected yet; limited-edition listings are.');
    }

    /** The TR book, on a hotel whose offer book is not swept: `not_covered` (`hotel-offer-book-not-collected`), no data (the SDK throws DataUnavailableException). */
    public static function bookNotCovered(): Response
    {
        return self::notCollected('market.offers', 'tr', 'The offer book is not collected on this hotel.', 'not_covered', 'hotel-offer-book-not-collected');
    }

    /** The DE book, stale (`sweep-overdue`) and incomplete: `detail` is the completeness slug (`unresolved-listings-omitted`). */
    public static function bookStaleIncomplete(): Response
    {
        $entry = ['hotel' => 'de', 'id' => '771100223', 'offer_id' => '771100223', 'price' => 52, 'serial' => 12, 'first_seen_at' => '2026-09-27T18:00:00Z', 'last_seen_at' => '2026-09-28T09:20:00Z'] + self::listing();

        return self::page('market.offers', [$entry], self::warmMeta(
            ['state' => 'stale', 'reason' => 'sweep-overdue', 'complete' => false, 'detail' => 'unresolved-listings-omitted'],
            ['count' => 1, 'limit' => 200, 'next_cursor' => null],
            self::LISTING_PROVENANCE,
            hotel: 'de',
            asOf: '2026-09-28T09:20:00Z',
            age: 3103,
        ));
    }

    /** A book filter matching nothing (`known_empty`, `no-open-offers-match`). */
    public static function bookEmpty(): Response
    {
        return self::page('market.offers', [], self::warmMeta(['state' => 'known_empty', 'reason' => 'no-open-offers-match'], ['count' => 0, 'limit' => 200, 'next_cursor' => null], self::LISTING_PROVENANCE));
    }

    // --- the LTD registry ----------------------------------------------------------------------

    /** The NL LTD registry: one line. */
    public static function ltdLines(): Response
    {
        return self::page('market.ltd', [[
            'furni' => self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie'), 'hotel' => 'nl',
            'serial_of' => 720, 'highest_serial_seen' => 711, 'distinct_serials_seen' => 268, 'open_serials' => 11, 'cheapest_open' => 46,
            'first_seen_at' => '2026-06-17T09:02:11Z', 'last_seen_at' => self::SWEEP,
        ]], self::warmMeta(['state' => 'available'], ['count' => 1, 'limit' => 50, 'next_cursor' => null], self::LTD_PROVENANCE, coverage: true));
    }

    /** No LTD line matches (`known_empty`, `no-match`). */
    public static function ltdLinesEmpty(): Response
    {
        return self::page('market.ltd', [], self::warmMeta(['state' => 'known_empty', 'reason' => 'no-match'], ['count' => 0, 'limit' => 50, 'next_cursor' => null], self::LTD_PROVENANCE, coverage: true));
    }

    // --- one item's market ---------------------------------------------------------------------

    /**
     * Throne's heads: every hotel it was priced on (nl, com, fi), or only `$hotel`'s (as a hotel
     * context's request is answered; fi is `no_offers`, a hotel it was never priced on has none).
     */
    public static function itemMarket(?string $hotel = null): Response
    {
        $heads = [
            ['hotel' => 'nl'] + self::head('priced', '2026-09-28T10:11:02Z', 60, 380, 385, 12),
            ['hotel' => 'com'] + self::head('priced', '2026-09-28T10:10:31Z', 60, 410, 402, 31),
            ['hotel' => 'fi'] + self::head('no_offers', '2026-09-28T04:30:09Z', 21600, null, 395, 0),
        ];
        $heads = $hotel === null ? $heads : array_values(array_filter($heads, static fn(array $h): bool => $h['hotel'] === $hotel));
        $meta = self::nearMeta($heads === [] ? '2026-09-28T10:11:02Z' : max(array_map(self::stamp(...), $heads)), $heads === [] ? ['state' => 'known_empty', 'reason' => 'item-never-priced'] : ['state' => 'available'], null, self::ITEM_PROVENANCE);
        if ($hotel !== null) {
            $meta = ['generated_at' => $meta['generated_at'], 'hotel' => $hotel] + $meta;
        }

        return self::answer('furni.market', ['furni' => self::ref('throne', 'Troon'), 'hotels' => $heads], $meta);
    }

    /**
     * The LTD wf_ltdproto_act_toggle_state's heads: `priced` on NL and `unknown` on COM (Habbo
     * reported nothing there), or only `$hotel`'s; its book and serials are {@see itemBookLimited()}
     * and {@see serials()}.
     */
    public static function ltdItemMarket(?string $hotel = null): Response
    {
        $heads = [
            ['hotel' => 'nl'] + self::head('priced', '2026-09-28T10:09:40Z', 300, 46, 52, 11),
            ['hotel' => 'com'] + self::head('unknown', '2026-09-28T09:58:31Z', 21600),
        ];
        $heads = $hotel === null ? $heads : array_values(array_filter($heads, static fn(array $h): bool => $h['hotel'] === $hotel));
        $meta = self::nearMeta($heads === [] ? '2026-09-28T10:09:40Z' : max(array_map(self::stamp(...), $heads)), $heads === [] ? ['state' => 'known_empty', 'reason' => 'item-never-priced'] : ['state' => 'available'], null, self::ITEM_PROVENANCE);
        if ($hotel !== null) {
            $meta = ['generated_at' => $meta['generated_at'], 'hotel' => $hotel] + $meta;
        }

        return self::answer('furni.market', ['furni' => self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie'), 'hotels' => $heads], $meta);
    }

    /** An item never priced on any requested hotel (`known_empty`, `item-never-priced`). */
    public static function itemNeverPriced(): Response
    {
        return self::answer(
            'furni.market',
            ['furni' => self::ref('hc_chr', 'HC Stoel'), 'hotels' => []],
            self::nearMeta('2026-09-28T10:11:02Z', ['state' => 'known_empty', 'reason' => 'item-never-priced'], null, self::ITEM_PROVENANCE),
        );
    }

    /** An LTD's NL book: listings with serials (`ltd` set, `offer_count` an integer). */
    public static function itemBookLimited(): Response
    {
        return self::answer('furni.market.offers', [
            'furni' => self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie'), 'hotel' => 'nl',
            'ltd' => ['serial_of' => 720], 'offer_count' => 2, 'cheapest' => 46, 'offers' => [self::listing(), self::listing('918175599', 52, 12)],
        ], self::warmMeta(['state' => 'available'], ['count' => 2, 'limit' => 100, 'next_cursor' => null], self::ITEM_LISTING_PROVENANCE));
    }

    /**
     * The LTD's DE book, stale (`sweep-overdue`) and incomplete: `detail` is the completeness slug
     * (`unresolved-listings-omitted`), so a page can show both notes.
     */
    public static function itemBookStaleIncomplete(): Response
    {
        $listing = ['hotel' => 'de', 'id' => '771100223', 'offer_id' => '771100223', 'price' => 52, 'serial' => 12, 'first_seen_at' => '2026-09-27T18:00:00Z', 'last_seen_at' => '2026-09-28T09:20:00Z'] + self::listing();

        return self::answer('furni.market.offers', [
            'furni' => self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie'), 'hotel' => 'de',
            'ltd' => ['serial_of' => 720], 'offer_count' => 1, 'cheapest' => 52, 'offers' => [$listing],
        ], self::warmMeta(
            ['state' => 'stale', 'reason' => 'sweep-overdue', 'complete' => false, 'detail' => 'unresolved-listings-omitted'],
            ['count' => 1, 'limit' => 100, 'next_cursor' => null],
            self::ITEM_LISTING_PROVENANCE,
            hotel: 'de',
            asOf: '2026-09-28T09:20:00Z',
            age: 3103,
        ));
    }

    /** An ordinary item's NL book: two variants, one count from an earlier sweep, so `offer_count` is null. */
    public static function itemBookGroups(): Response
    {
        $old = ['id' => '0f1e2d3c4b5a69788796a5b4c3d2e1f0', 'variant_id' => '0f1e2d3c4b5a69788796a5b4c3d2e1f0', 'price' => 455,
            'representative' => ['offer_id' => '918209876', 'price' => 455, 'since' => '2026-09-28T08:12:40Z'],
            'offer_count' => 4, 'counted_at' => '2026-09-28T08:12:40Z', 'first_seen_at' => '2026-09-27T22:30:00Z'] + self::group();

        return self::answer('furni.market.offers', [
            'furni' => self::ref('throne', 'Troon'), 'hotel' => 'nl', 'ltd' => null, 'offer_count' => null, 'cheapest' => 380, 'offers' => [self::group(), $old],
        ], self::warmMeta(['state' => 'available'], ['count' => 2, 'limit' => 100, 'next_cursor' => null], self::ITEM_GROUP_PROVENANCE));
    }

    /** An ordinary item's book while groups are not held: `not_collected` (the SDK throws DataUnavailableException). */
    public static function itemBookNotCollected(): Response
    {
        return self::notCollected('furni.market.offers', 'nl', 'Grouped offers for ordinary items are not collected yet.');
    }

    /** An LTD's NL serial sightings: serial 12 listed twice (two sightings). */
    public static function serials(): Response
    {
        return self::answer('furni.market.serials', [
            'furni' => self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie'), 'hotel' => 'nl', 'serial_of' => 720, 'distinct_serials_seen' => 268,
            'sightings' => [
                ['serial' => 12, 'serial_of' => 720, 'offer_id' => '901222018', 'price' => 60, 'first_seen_at' => '2026-06-18T12:04:00Z', 'last_seen_at' => '2026-06-21T08:11:00Z', 'open' => false, 'gaps' => 0],
                ['serial' => 12, 'serial_of' => 720, 'offer_id' => '917998411', 'price' => 44, 'first_seen_at' => '2026-09-10T19:30:00Z', 'last_seen_at' => self::SWEEP, 'open' => true, 'gaps' => 2],
            ],
        ], self::warmMeta(['state' => 'available'], ['count' => 2, 'limit' => 100, 'next_cursor' => null], self::SERIALS_PROVENANCE, coverage: true));
    }

    /** Serials of an item that carries none (`known_empty`, `not-limited-edition`). */
    public static function serialsNotLimitedEdition(): Response
    {
        return self::answer(
            'furni.market.serials',
            ['furni' => self::ref('throne', 'Troon'), 'hotel' => 'nl', 'serial_of' => null, 'distinct_serials_seen' => 0, 'sightings' => []],
            self::warmMeta(['state' => 'known_empty', 'reason' => 'not-limited-edition'], ['count' => 0, 'limit' => 100, 'next_cursor' => null], self::SERIALS_PROVENANCE, coverage: true),
        );
    }

    // --- failure -------------------------------------------------------------------------------

    /** The market cannot be served now: 503 `temporarily-unavailable` with `Retry-After` (the SDK throws TemporarilyUnavailableException). */
    public static function unavailable(): Response
    {
        return MockResponse::problem(503, 'temporarily-unavailable', 'The market cannot be served right now.', [], ['Retry-After' => '30']);
    }

    // --- transports ----------------------------------------------------------------------------

    /**
     * A transport answering the market routes with the default fixtures: NL prices / book / LTD
     * registry, FR prices stale, DE book stale and incomplete, TR book not covered, `ltd=false` not collected, throne's
     * heads and the LTD's (both filtered by `hotel`), the LTD's NL book (its DE book stale and
     * incomplete) and serials, throne's group book and its serials (`not-limited-edition`). Any
     * other route is a 404.
     */
    public static function transport(): MockTransport
    {
        return new MockTransport(static function (Request $request): Response {
            $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);

            return match (true) {
                $path === '/hotels/nl/market/prices' => self::prices(),
                $path === '/hotels/fr/market/prices' => self::pricesStale(),
                $path === '/hotels/nl/market/offers' && ($query['ltd'] ?? null) === 'false' => self::bookNotCollected(),
                $path === '/hotels/nl/market/offers' && ($query['ltd'] ?? null) === 'true' => self::bookListings(),
                $path === '/hotels/nl/market/offers' => self::book(),
                $path === '/hotels/de/market/offers' => self::bookStaleIncomplete(),
                $path === '/hotels/tr/market/offers' => self::bookNotCovered(),
                $path === '/hotels/nl/market/ltd' => self::ltdLines(),
                $path === '/furni/throne/market' => self::itemMarket($query['hotel'] ?? null),
                $path === '/furni/hc_chr/market' => self::itemNeverPriced(),
                $path === '/furni/wf_ltdproto_act_toggle_state/market' => self::ltdItemMarket($query['hotel'] ?? null),
                $path === '/furni/wf_ltdproto_act_toggle_state/market/offers' && ($query['hotel'] ?? null) === 'de' => self::itemBookStaleIncomplete(),
                $path === '/furni/throne/market/offers' => self::itemBookGroups(),
                $path === '/furni/wf_ltdproto_act_toggle_state/market/offers' => self::itemBookLimited(),
                $path === '/furni/throne/market/serials' => self::serialsNotLimitedEdition(),
                $path === '/furni/wf_ltdproto_act_toggle_state/market/serials' => self::serials(),
                preg_match('#^/hotels/([a-z]+)/market/events$#', $path, $m) === 1 => self::events($m[1], $query),
                preg_match('#^/furni/([A-Za-z0-9_.*-]+)/market/events$#', $path, $m) === 1 => self::itemEvents($m[1], $query['hotel'] ?? 'nl', $query),
                preg_match('#^/furni/([A-Za-z0-9_.*-]+)/market/history$#', $path, $m) === 1 => self::history($m[1], $query),
                default => MockResponse::problem(404, 'not-found', "MarketFixtures has no answer for {$path}."),
            };
        });
    }

    // --- the market log (S8a) ------------------------------------------------------------------

    /** A watermark for `events()->watch()`: the head's newest `detected_at` (10:08:12) minus 120 s. */
    public const LOG_W0 = '2026-09-17T10:06:12Z';

    /** Events per fixture page of the market log, so the full log has a second page. */
    public const EVENTS_PER_PAGE = 5;

    /**
     * The hotel's market log (`/hotels/{hotel}/market/events`), newest first, filtered as the server
     * does (`types`, `classname`, `since`, `until`): every type at least once, wide (`scrape_diff`)
     * and narrow (`sweep_diff`) windows, a first scrape with `earliest` null, and two LTD listings
     * (one with its series size unpublished: listings exist for limited editions only). A `since` at or after {@see LOG_W0} also serves one event newer than the head (the
     * catch-up), so a watch sees the head's newest event again and one new one. Per hotel: FR
     * `event-feed-lagging` (stale), DE `unresolved-listings-omitted` and ES the listing half not
     * collected (both `complete: false`), FI the whole feed not collected (`data: null`).
     *
     * @param array<string, string> $query
     */
    public static function events(string $hotel = 'nl', array $query = []): Response
    {
        if ($hotel === 'fi') {
            return self::answer('market.events', null, self::logMeta($hotel, ['state' => 'not_collected', 'reason' => 'event-feed-not-collected', 'detail' => 'Neither half of the market log is held for this hotel yet.'], null));
        }
        $rows = self::logRows($hotel, $query, null);
        $availability = match (true) {
            $rows === [] => ['state' => 'known_empty', 'reason' => 'no-events-in-window'],
            $hotel === 'fr' => ['state' => 'stale', 'reason' => 'event-feed-lagging', 'detail' => 'The newest event is older than 10 minutes while the price head has moved.'],
            $hotel === 'de' => ['state' => 'available', 'complete' => false, 'reason' => 'unresolved-listings-omitted', 'detail' => 'A listing whose item cannot be identified appeared in the window.'],
            $hotel === 'es' => ['state' => 'available', 'complete' => false, 'reason' => 'event-feed-not-collected', 'detail' => 'Only the listing half of the log is held for this hotel.'],
            default => ['state' => 'available'],
        };

        return self::logPage('market.events', $hotel, $rows, $query, $availability);
    }

    /** No event in the window: `known_empty` `no-events-in-window`. */
    public static function eventsNone(): Response
    {
        return self::events('nl', ['since' => '2026-09-18T00:00:00Z']);
    }

    /**
     * One row of a type this SDK does not know, which `MarketEvent` reads as `Unrecognized`.
     * Deliberately not contract-valid (the vocabulary is closed until an errata adds a type).
     */
    public static function eventsWithUnrecognizedType(): Response
    {
        $row = ['type' => 'market.fixture_unknown'] + self::logEvents('nl')[2];

        return self::logPage('market.events', 'nl', [$row], [], ['state' => 'available']);
    }

    /**
     * One item's log on `$hotel` (`/furni/{cn}/market/events?hotel=`): throne and the LTD have
     * mixed events, {@see QUIET} none (`no-events-in-window`); any other classname is a 404.
     *
     * @param array<string, string> $query
     */
    public static function itemEvents(string $classname = 'throne', string $hotel = 'nl', array $query = []): Response
    {
        $known = array_unique(array_map(static fn(array $e): string => $e['subject']['id'], self::logEvents($hotel)));
        if ($classname !== self::QUIET && ! in_array($classname, $known, true)) {
            return MockResponse::problem(404, 'not-found', "No item {$classname}.");
        }
        $rows = self::logRows($hotel, $query, $classname);

        return self::logPage('furni.market.events', $hotel, $rows, $query, $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-events-in-window'] : ['state' => 'available']);
    }

    /** An item with no market event: `known_empty` `no-events-in-window`. */
    public const QUIET = 'chair_plasto';

    /**
     * A delta sequence on NL prices, for `prices()->watch()`:
     *
     * - first poll (no watermark): throne, chair_norja, sofa_silo; leaves {@see DELTA_W0};
     * - `watch(DELTA_W0)->poll()`: throne again (the overlap), sofa_silo restamped at a new price,
     *   rare_parasol new; leaves {@see DELTA_W1}. chair_norja expired in between, keeping its stamp,
     *   so it is not in this delta;
     * - `watch(…)->expired()`: chair_norja, `expired`;
     * - `watch(DELTA_W1)->poll()`: rare_parasol and sofa_silo again (the overlap), nothing new.
     */
    public static function deltaTransport(): MockTransport
    {
        $throne = self::priceRow('throne', 'Troon', 'priced', '2026-09-28T10:11:02Z', 60, price: 380, average: 385, offers: 12);
        $sofa = self::priceRow('sofa_silo', 'Silo Bank', 'priced', '2026-09-28T10:12:30Z', 60, price: 1100, average: 1120, offers: 4);
        $parasol = self::priceRow('rare_parasol', 'Parasol', 'priced', '2026-09-28T10:12:10Z', 300, price: 25, offers: 9);

        return new MockTransport(static function (Request $request) use ($throne, $sofa, $parasol): Response {
            $query = MockTransport::queryOf($request);
            $rows = match (true) {
                ($query['state'] ?? null) === 'expired' => [self::priceRow('chair_norja', 'Norja Stoel', 'expired', '2026-09-28T10:09:00Z', null)],
                ($query['changed_since'] ?? null) === self::DELTA_W1 => [$parasol, $sofa],
                ($query['changed_since'] ?? null) === self::DELTA_W0 => [$parasol, $sofa, $throne],
                isset($query['changed_since']) => [],
                default => [
                    self::priceRow('chair_norja', 'Norja Stoel', 'priced', '2026-09-28T10:09:00Z', 300, price: 70, offers: 2),
                    self::priceRow('sofa_silo', 'Silo Bank', 'priced', '2026-09-28T10:05:00Z', 60, price: 1150, average: 1120, offers: 5),
                    $throne,
                ],
            };
            $asOf = $rows === [] ? '2026-09-28T10:11:30Z' : max(array_map(self::stamp(...), $rows));

            return self::page('market.prices', $rows, self::nearMeta($asOf, $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-priced-items-match'] : ['state' => 'available'], ['count' => count($rows), 'limit' => 1000, 'next_cursor' => null]));
        });
    }

    // --- market history (hourly; daily answers not_collected for a hotel with no daily point yet) ---

    /**
     * The newest closed hour of the hourly fixtures (an hour start); the week runs back from it.
     */
    public const HISTORY_AS_OF = '2026-09-28T09:00:00Z';

    /**
     * The quiet hour in the hourly week: observed (`samples` > 0) with nothing listed, so a point with
     * `open_offers` 0 and null prices, never a gap. A live item looks exactly like this.
     */
    public const HISTORY_QUIET = '2026-09-26T04:00:00Z';

    /** The gap in the hourly week: six hours on 24 September with no observation, so no points. */
    public const HISTORY_GAP = ['2026-09-24T02:00:00Z', '2026-09-24T07:00:00Z'];

    /**
     * `/furni/{cn}/market/history`, as the server answers the request's query. Throne on NL hourly is
     * a normal week ending {@see HISTORY_AS_OF}, with the six-hour {@see HISTORY_GAP} and the quiet
     * hour {@see HISTORY_QUIET} (162 points);
     * `limit` and `cursor` page it. The other cases, by request:
     * - `resolution` omitted or `daily`: thirty closed days of daily points ({@see DAILY_ITEM} describes
     *   them), except `chair_norja`, whose daily answer is `known_empty` `no-activity-in-window` (a state
     *   that belongs to daily only), and TR, the one hotel with no daily point yet:
     *   `not_collected` `daily-not-collected`;
     * - FR: `stale` `buckets-not-closed` (the hotel's newest hour is late), points still served;
     * - TR: `not_collected` `hourly-not-collected` (no hourly buckets held for the hotel);
     * - `hc_chr` and `chair_norja`: `not_collected` `hourly-not-observed` (held, but the item was seen
     *   in no hour). On hourly, no points is always this, never `known_empty`: an observed hour
     *   is always a point, with `open_offers` 0 and null prices when nothing was listed;
     * - a `from` more than 90 days before {@see HISTORY_AS_OF}: 400 `invalid-parameter`;
     * - an unknown classname: 404.
     *
     * @param array<string, string> $query the request's query, as sent
     */
    public static function history(string $classname = 'throne', array $query = ['hotel' => 'nl', 'resolution' => 'hourly']): Response
    {
        $hotel = $query['hotel'] ?? 'nl';
        if (! in_array($classname, ['throne', 'hc_chr', 'chair_norja', self::DAILY_ITEM], true)) {
            return MockResponse::problem(404, 'not-found', "No furni {$classname}.");
        }
        if ($classname === self::DAILY_ITEM) {
            return self::dailyAnswer($classname, $hotel, $query);
        }
        if (($query['resolution'] ?? 'daily') !== 'hourly' && $classname === 'chair_norja') {
            $meta = self::historyMeta($hotel, '2026-09-27T00:00:00Z', ['state' => 'known_empty', 'reason' => 'no-activity-in-window'], 'daily') + ['page' => ['count' => 0, 'limit' => (int) ($query['limit'] ?? 400), 'next_cursor' => null]];

            return self::answer('furni.market.history', ['furni' => self::ref($classname, self::HISTORY_NAMES[$classname]), 'hotel' => $hotel, 'resolution' => 'daily', 'points' => []], $meta);
        }
        if (($query['resolution'] ?? 'daily') !== 'hourly') {
            return $hotel === 'tr'
                ? self::historyNothing($hotel, 'daily', 'not_collected', 'daily-not-collected', 'No daily point is served for this hotel yet.')
                : self::dailyAnswer($classname, $hotel, $query);
        }
        if (isset($query['from']) && $query['from'] < '2026-06-30') {
            return MockResponse::problem(400, 'invalid-parameter', 'resolution=hourly is limited to the last 90 days.', ['param' => 'from']);
        }
        if ($hotel === 'tr') {
            return self::historyNothing($hotel, 'hourly', 'not_collected', 'hourly-not-collected', 'Hourly buckets are not held for this hotel yet.');
        }
        if ($classname === 'hc_chr' || $classname === 'chair_norja') {
            return self::historyNothing($hotel, 'hourly', 'not_collected', 'hourly-not-observed', 'The item was not observed in any hour of the window.');
        }
        $points = match (true) {
            $hotel === 'fr' => self::hourlyWeek(24, '2026-09-28T03:00:00Z'),   // the hotel's newest hour is 7 hours old
            default => self::hourlyWeek(168),
        };
        $limit = (int) ($query['limit'] ?? 400);
        $offset = (int) ltrim($query['cursor'] ?? 'o0', 'o');
        $slice = array_slice($points, $offset, $limit);
        $availability = match (true) {
            $hotel === 'fr' => ['state' => 'stale', 'reason' => 'buckets-not-closed', 'detail' => 'The newest hourly bucket on this hotel is more than four hours old.'],
            default => ['state' => 'available'],
        };
        $newest = $points[count($points) - 1]['bucket'];
        $meta = self::historyMeta($hotel, $newest, $availability) + ['page' => ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $offset + $limit < count($points) ? 'o'.($offset + $limit) : null]];

        return self::answer('furni.market.history', ['furni' => self::ref($classname, self::HISTORY_NAMES[$classname]), 'hotel' => $hotel, 'resolution' => 'hourly', 'points' => $slice], $meta);
    }

    /**
     * `chair_daily` on NL, daily: 30 closed days, 2026-08-29 to 2026-09-27 (`source` and `credit` on every point; the credit is per row, so the meta has no `credits`). The
     * first nine days are relayed from the archive (`habboapi.site`, with the credit, except 2026-09-01:
     * relayed with no credit, which the contract does not produce but a client must survive), the rest
     * are our own (`furni.info`, credit null), and 2026-09-04 has no point (Habbo publishes only days with sales).
     * `from`/`to` (dates) narrow the window; the series is one page.
     */
    public static function historyDaily(): Response
    {
        return self::history(self::DAILY_ITEM, ['hotel' => 'nl', 'resolution' => 'daily']);
    }

    /** @param array<string, string> $query */
    private static function dailyAnswer(string $classname, string $hotel, array $query): Response
    {
        if ($hotel === 'tr' && ($query['resolution'] ?? 'daily') !== 'hourly') {
            return self::historyNothing($hotel, 'daily', 'not_collected', 'daily-not-collected', 'No daily point is served for this hotel yet.');
        }
        if (($query['resolution'] ?? 'daily') === 'hourly') {
            return self::historyNothing($hotel, 'hourly', 'not_collected', 'hourly-not-observed', 'The item was not observed in any hour of the window.');
        }
        $points = [];
        $day = new \DateTimeImmutable('2026-08-29T00:00:00Z');
        for ($i = 0; $i < 30; ++$i, $day = $day->modify('+1 day')) {
            $bucket = $day->format('Y-m-d');
            if ($bucket === '2026-09-04') {
                continue;   // a day without sales: no point, never a zero
            }
            $sold = 2 + ($i * 3) % 5;
            $average = 41000 + (($i * 7) % 11) * 250;
            $archived = $i < 9;
            $points[] = ['bucket' => $bucket, 'average_price' => $average, 'sold_count' => $sold, 'credit_volume' => $average * $sold, 'open_offers' => 3 + $i % 4,
                'source' => $archived ? 'habboapi.site' : 'furni.info', 'credit' => $archived && $i !== 3 ? self::DAILY_CREDIT : null];   // day 3: relayed, no credit stated (a defensive case)
        }
        $points = array_values(array_filter($points, static fn(array $p): bool => ($query['from'] ?? '0000') <= $p['bucket'] && $p['bucket'] <= ($query['to'] ?? '9999')));
        $meta = self::historyMeta($hotel, '2026-09-27T00:00:00Z', ['state' => 'available'], 'daily') + ['page' => ['count' => count($points), 'limit' => (int) ($query['limit'] ?? 400), 'next_cursor' => null]];

        return self::answer('furni.market.history', ['furni' => self::ref($classname, self::HISTORY_NAMES[$classname]), 'hotel' => $hotel, 'resolution' => 'daily', 'points' => $points], $meta);
    }

    /** NL hourly, the normal week with its gap. */
    public static function historyHourly(): Response
    {
        return self::history();
    }

    /** NL hourly, the week's second page at 100 points. */
    public static function historyHourlyPage2(): Response
    {
        return self::history('throne', ['hotel' => 'nl', 'resolution' => 'hourly', 'limit' => '100', 'cursor' => 'o100']);
    }

    /** FR hourly: `stale` `buckets-not-closed`, the last day still served. */
    public static function historyStale(): Response
    {
        return self::history('throne', ['hotel' => 'fr', 'resolution' => 'hourly']);
    }

    /** TR hourly: `not_collected` `hourly-not-collected`. */
    public static function historyHourlyNotCollected(): Response
    {
        return self::history('throne', ['hotel' => 'tr', 'resolution' => 'hourly']);
    }

    /** `hc_chr` hourly on NL: `not_collected` `hourly-not-observed`. */
    public static function historyHourlyNotObserved(): Response
    {
        return self::history('hc_chr');
    }

    /** TR daily: the one hotel with no daily point yet, `not_collected` `daily-not-collected`. */
    public static function historyDailyNotCollected(): Response
    {
        return self::history('throne', ['hotel' => 'tr', 'resolution' => 'daily']);
    }

    /**
     * `chair_norja` daily on NL: `known_empty` `no-activity-in-window`, no points. A daily-only state
     *.
     */
    public static function historyNoActivity(): Response
    {
        return self::history('chair_norja', ['hotel' => 'nl', 'resolution' => 'daily']);
    }

    private const HISTORY_NAMES = ['throne' => 'Troon', 'hc_chr' => 'HC Stoel', 'chair_norja' => 'Norja Stoel', self::DAILY_ITEM => 'Dagstoel'];

    /** The one item whose daily history is served (the others answer `daily-not-collected`). */
    public const DAILY_ITEM = 'chair_daily';
    public const DAILY_CREDIT = 'Collected by QDave, habboapi.site';

    /**
     * The last `$hours` hours ending `$end`, ascending, without the {@see HISTORY_GAP}
     * hours. Deterministic: the price range drifts through the day, the stock with it.
     *
     * @return list<array{bucket: string, average_price: null, sold_count: null, credit_volume: null, open_offers: int, min_price: int|null, max_price: int|null, samples: int, source: string, credit: null}>
     */
    private static function hourlyWeek(int $hours, string $end = self::HISTORY_AS_OF): array
    {
        $end = new \DateTimeImmutable($end);
        $points = [];
        for ($i = $hours - 1; $i >= 0; --$i) {
            $at = $end->modify("-{$i} hours");
            $bucket = $at->format('Y-m-d\TH:i:s\Z');
            if ($bucket >= self::HISTORY_GAP[0] && $bucket <= self::HISTORY_GAP[1]) {
                continue;
            }
            $hour = (int) $at->format('G');
            $min = 372 + ($hour % 6) * 3;
            $quiet = $bucket === self::HISTORY_QUIET;   // observed, nothing listed
            $points[] = ['bucket' => $bucket, 'average_price' => null, 'sold_count' => null, 'credit_volume' => null,
                'open_offers' => $quiet ? 0 : 9 + $hour % 5, 'min_price' => $quiet ? null : $min, 'max_price' => $quiet ? null : $min + 18 + $hour % 4, 'samples' => 7 + $hour % 3, 'source' => 'furni.info', 'credit' => null];
        }

        return $points;
    }

    /**
     * @param array<string, mixed> $availability
     *
     * @return array<string, mixed>
     */
    private static function historyMeta(string $hotel, string $asOf, array $availability, string $resolution = 'hourly'): array
    {
        $generated = new \DateTimeImmutable('2026-09-28T10:11:43Z');
        $hourly = $resolution === 'hourly';

        return [
            'generated_at' => $generated->format('Y-m-d\TH:i:s\Z'), 'hotel' => $hotel,
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'closed', 'cadence_class' => 'batch', 'cadence_s' => $hourly ? 3600 : 86400,
                'next_expected_at' => $hourly ? '2026-09-28T11:00:00Z' : '2026-09-29T03:00:00Z', 'age_s' => $generated->getTimestamp() - (new \DateTimeImmutable($asOf))->getTimestamp()],
            'provenance' => $hourly ? ['default' => 'fact', 'fields' => ['points.samples' => 'observed']] : ['default' => 'fact'],
            'availability' => $availability,
            'coverage' => ['dataset' => 'price_history', 'hotels' => self::HOTELS, 'since' => $hourly ? '2026-06-30' : '2023-11-11', 'cadence_class' => 'batch'],
        ];
    }

    /** A `data: null` history answer: no page. */
    private static function historyNothing(string $hotel, string $resolution, string $state, string $reason, string $detail): Response
    {
        return self::answer('furni.market.history', null, self::historyMeta($hotel, self::HISTORY_AS_OF, ['state' => $state, 'reason' => $reason, 'detail' => $detail], $resolution));
    }

    /**
     * Every fixture by name, with the operation it answers and whether it is contract-valid
     * (only the forward-compatibility case is not). The SDK's contract suite validates the valid ones.
     *
     * @return array<string, array{operation: string, response: Response, contractValid: bool}>
     */
    public static function all(): array
    {
        $out = [];
        foreach ([
            'prices' => 'market.prices', 'pricesStale' => 'market.prices', 'pricesEmpty' => 'market.prices',
            'book' => 'market.offers', 'bookListings' => 'market.offers', 'bookListingsOnly' => 'market.offers', 'bookNotCollected' => 'market.offers',
            'bookNotCovered' => 'market.offers', 'bookStaleIncomplete' => 'market.offers', 'bookEmpty' => 'market.offers',
            'ltdLines' => 'market.ltd', 'ltdLinesEmpty' => 'market.ltd',
            'itemMarket' => 'furni.market', 'itemNeverPriced' => 'furni.market',
            'ltdItemMarket' => 'furni.market',
            'itemBookLimited' => 'furni.market.offers', 'itemBookStaleIncomplete' => 'furni.market.offers', 'itemBookGroups' => 'furni.market.offers', 'itemBookNotCollected' => 'furni.market.offers',
            'serials' => 'furni.market.serials', 'serialsNotLimitedEdition' => 'furni.market.serials',
            'unavailable' => 'market.prices',
            'historyHourly' => 'furni.market.history', 'historyHourlyPage2' => 'furni.market.history', 'historyStale' => 'furni.market.history',
            'historyHourlyNotCollected' => 'furni.market.history', 'historyHourlyNotObserved' => 'furni.market.history',
            'historyDailyNotCollected' => 'furni.market.history', 'historyNoActivity' => 'furni.market.history',
        ] as $name => $operation) {
            $out[$name] = ['operation' => $operation, 'response' => self::$name(), 'contractValid' => true];
        }
        $out['itemMarket(nl)'] = ['operation' => 'furni.market', 'response' => self::itemMarket('nl'), 'contractValid' => true];
        $out['itemMarket(de)'] = ['operation' => 'furni.market', 'response' => self::itemMarket('de'), 'contractValid' => true];
        $out['ltdItemMarket(nl)'] = ['operation' => 'furni.market', 'response' => self::ltdItemMarket('nl'), 'contractValid' => true];
        $out['historyDaily'] = ['operation' => 'furni.market.history', 'response' => self::historyDaily(), 'contractValid' => true];
        $out['pricesWithUnrecognizedState'] = ['operation' => 'market.prices', 'response' => self::pricesWithUnrecognizedState(), 'contractValid' => false];

        // The market log (S8a).
        foreach (['nl', 'fr', 'de', 'es', 'fi'] as $hotel) {
            $out["events({$hotel})"] = ['operation' => 'market.events', 'response' => self::events($hotel), 'contractValid' => true];
        }
        $out['eventsPage2'] = ['operation' => 'market.events', 'response' => self::events('nl', ['cursor' => 'o'.self::EVENTS_PER_PAGE]), 'contractValid' => true];
        $out['eventsCatchUp'] = ['operation' => 'market.events', 'response' => self::events('nl', ['since' => self::LOG_W0]), 'contractValid' => true];
        $out['eventsNone'] = ['operation' => 'market.events', 'response' => self::eventsNone(), 'contractValid' => true];
        $out['eventsWithUnrecognizedType'] = ['operation' => 'market.events', 'response' => self::eventsWithUnrecognizedType(), 'contractValid' => false];
        $out['itemEvents(throne)'] = ['operation' => 'furni.market.events', 'response' => self::itemEvents(), 'contractValid' => true];
        $out['itemEvents(ltd)'] = ['operation' => 'furni.market.events', 'response' => self::itemEvents('wf_ltdproto_act_toggle_state'), 'contractValid' => true];
        $out['itemEventsNone'] = ['operation' => 'furni.market.events', 'response' => self::itemEvents(self::QUIET), 'contractValid' => true];
        $out['itemEventsUnknown'] = ['operation' => 'furni.market.events', 'response' => self::itemEvents('fixture_nosuch'), 'contractValid' => true];

        return $out;
    }

    // --- building blocks -----------------------------------------------------------------------

    private const BOOK_PROVENANCE = ['default' => 'fact', 'fields' => ['first_seen_at' => 'observed', 'last_seen_at' => 'observed', 'gaps' => 'observed', 'offer_count' => 'observed', 'counted_at' => 'observed']];

    private const LISTING_PROVENANCE = ['default' => 'fact', 'fields' => ['first_seen_at' => 'observed', 'last_seen_at' => 'observed', 'gaps' => 'observed']];

    private const LTD_PROVENANCE = ['default' => 'observed', 'fields' => ['furni' => 'fact', 'serial_of' => 'fact', 'cheapest_open' => 'fact']];

    private const ITEM_PROVENANCE = ['default' => 'fact', 'fields' => ['hotels.freshness' => 'observed', 'hotels.state' => 'derived']];

    private const ITEM_LISTING_PROVENANCE = ['default' => 'fact', 'fields' => ['offers.first_seen_at' => 'observed', 'offers.last_seen_at' => 'observed', 'offers.gaps' => 'observed', 'offer_count' => 'observed']];

    private const ITEM_GROUP_PROVENANCE = ['default' => 'fact', 'fields' => ['offers.first_seen_at' => 'observed', 'offers.last_seen_at' => 'observed', 'offers.offer_count' => 'observed', 'offers.counted_at' => 'observed', 'offer_count' => 'observed']];

    private const SERIALS_PROVENANCE = ['default' => 'observed', 'fields' => ['furni' => 'fact', 'serial_of' => 'fact', 'sightings.serial' => 'fact', 'sightings.offer_id' => 'fact', 'sightings.price' => 'fact']];

    /** @return list<LogEvent> the full log on `$hotel`, newest first */
    private static function logEvents(string $hotel): array
    {
        $ltd = self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie');
        $throne = self::ref('throne', 'Troon');
        // Listings are limited editions only (a grouped item's moves are its scrape_diff events): this one's series size is unpublished.
        $ordinary = ['kind' => 'listing', 'id' => '918177101', 'offer_id' => '918177101', 'furni' => $throne, 'hotel' => $hotel, 'price' => 375, 'serial' => 213, 'serial_of' => null, 'time_left_s' => null,
            'first_seen_at' => '2026-09-17T10:05:30Z', 'last_seen_at' => '2026-09-17T10:05:30Z', 'gaps' => 0];
        $state = static fn(int $offers, ?int $price): array => ['open_offers' => $offers, 'current_price' => $price];

        return [
            self::logEvent($hotel, '01J8EZ3AAAAAAAAAAAAAAAAAAA', 'market.offer_vanished', $ltd, ['hotel' => $hotel] + self::listing('918175534', 46, 399), null, '2026-09-17T10:08:12Z', '2026-09-17T10:01:03Z', 'sweep_diff'),
            self::logEvent($hotel, '01J8EZ1AAAAAAAAAAAAAAAAAAA', 'market.offer_listed', $throne, null, $ordinary, '2026-09-17T10:05:30Z', '2026-09-17T09:58:40Z', 'sweep_diff'),
            self::logEvent($hotel, '01J8EYQAAAAAAAAAAAAAAAAAAA', 'market.price_dropped', $throne, ['current_price' => 400], ['current_price' => 380], '2026-09-17T10:05:00Z', '2026-09-17T10:04:00Z', 'scrape_diff'),
            self::logEvent($hotel, '01J8EY5AAAAAAAAAAAAAAAAAAA', 'market.price_rose', self::ref('sofa_silo', 'Silo Bank'), ['current_price' => 120], ['current_price' => 135], '2026-09-17T09:40:00Z', '2026-09-17T04:05:00Z', 'scrape_diff'),
            self::logEvent($hotel, '01J8EXPAAAAAAAAAAAAAAAAAAA', 'market.listed', self::ref('rare_parasol', 'Parasol'), $state(2, 700), $state(5, 690), '2026-09-17T08:30:00Z', '2026-09-17T07:30:00Z', 'scrape_diff'),
            self::logEvent($hotel, '01J8EXBAAAAAAAAAAAAAAAAAAA', 'market.delisted', self::ref('rare_parasol', 'Parasol'), $state(5, 690), $state(2, 700), '2026-09-17T07:10:00Z', '2026-09-17T06:10:00Z', 'scrape_diff'),
            self::logEvent($hotel, '01J8EWNAAAAAAAAAAAAAAAAAAA', 'market.appeared', self::ref('chair_norja', 'Norja Stoel'), null, $state(1, 90), '2026-09-17T06:00:00Z', '2026-09-17T00:00:00Z', 'scrape_diff'),
            self::logEvent($hotel, '01J8EWAAAAAAAAAAAAAAAAAAAA', 'market.disappeared', self::ref('hc_chr', 'HC Stoel'), $state(1, 5000), null, '2026-09-17T05:00:00Z', '2026-09-16T23:00:00Z', 'scrape_diff'),
            self::logEvent($hotel, '01J8EVAAAAAAAAAAAAAAAAAAAA', 'market.price_dropped', $ltd, ['current_price' => 52], ['current_price' => 46], '2026-09-17T04:00:00Z', null, 'scrape_diff'),
        ];
    }

    /**
     * @param array{kind: string, id: string, name: string} $subject
     * @param array<string, mixed>|null                     $before
     * @param array<string, mixed>|null                     $after
     *
     * @return LogEvent
     */
    private static function logEvent(string $hotel, string $id, string $type, array $subject, ?array $before, ?array $after, string $detected, ?string $earliest, string $basis): array
    {
        return ['id' => $id, 'revision' => 1, 'type' => $type, 'hotel' => $hotel, 'subject' => $subject, 'object' => null, 'before' => $before, 'after' => $after,
            'timing' => ['detected_at' => $detected, 'occurred_at' => null, 'basis' => $basis, 'earliest' => $earliest, 'latest' => $detected], 'provenance' => ['kind' => 'observed', 'source' => 'furni']];
    }

    /**
     * The log filtered as the server does, newest first; a `since` at or after {@see LOG_W0} adds the
     * catch-up event (newer than the head).
     *
     * @param array<string, string> $query
     *
     * @return list<LogEvent>
     */
    private static function logRows(string $hotel, array $query, ?string $classname): array
    {
        $rows = self::logEvents($hotel);
        if (($query['since'] ?? '') >= self::LOG_W0) {
            array_unshift($rows, self::logEvent($hotel, '01J8F0BAAAAAAAAAAAAAAAAAAA', 'market.price_rose', self::ref('throne', 'Troon'), ['current_price' => 380], ['current_price' => 395], '2026-09-17T10:12:30Z', '2026-09-17T10:05:00Z', 'scrape_diff'));
        }
        $types = isset($query['types']) ? explode(',', $query['types']) : null;
        $classname ??= $query['classname'] ?? null;

        return array_values(array_filter($rows, static fn(array $e): bool => ($types === null || in_array($e['type'], $types, true))
            && ($classname === null || $e['subject']['id'] === $classname)
            && (! isset($query['since']) || $e['timing']['detected_at'] >= $query['since'])
            && (! isset($query['until']) || $e['timing']['detected_at'] < $query['until'])));
    }

    /**
     * @param list<LogEvent>        $rows
     * @param array<string, string> $query
     * @param array<string, mixed>  $availability
     */
    private static function logPage(string $operation, string $hotel, array $rows, array $query, array $availability): Response
    {
        $limit = (int) ($query['limit'] ?? 50);
        $offset = (int) ltrim($query['cursor'] ?? 'o0', 'o');
        $size = min($limit, self::EVENTS_PER_PAGE);
        $slice = array_slice($rows, $offset, $size);

        return self::answer($operation, $slice, self::logMeta($hotel, $availability, ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $offset + $size < count($rows) ? 'o'.($offset + $size) : null], $slice[0]['timing']['detected_at'] ?? '2026-09-17T10:08:12Z'));
    }

    /**
     * @param array<string, mixed>      $availability
     * @param array<string, mixed>|null $page
     *
     * @return array<string, mixed>
     */
    private static function logMeta(string $hotel, array $availability, ?array $page, string $asOf = '2026-09-17T10:08:12Z'): array
    {
        $meta = ['generated_at' => '2026-09-17T10:11:43Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 211],
            'provenance' => ['default' => 'observed'], 'availability' => $availability,
            'coverage' => ['dataset' => 'market_events', 'hotels' => self::HOTELS, 'since' => '2026-02-03', 'cadence_class' => 'warm', 'oldest_available' => '2026-02-03T19:56:54Z',
                'note' => 'Price and offer-count changes since 2026-02-03; individual listings appearing and vanishing since 2026-09-15.']];
        if ($page !== null) {
            $meta['page'] = $page;
        }

        return $meta;
    }

    /** @param array<string, mixed> $row a head or price row */
    private static function stamp(array $row): string
    {
        $freshness = $row['freshness'] ?? null;

        return is_array($freshness) && is_string($freshness['as_of'] ?? null) ? $freshness['as_of'] : throw new \LogicException('A head carries its stamp.');
    }

    /** @return array{kind: string, id: string, name: string} */
    private static function ref(string $classname, string $name): array
    {
        return ['kind' => 'furni', 'id' => $classname, 'name' => $name];
    }

    /** @return array<string, mixed> a PriceHead without its hotel */
    private static function head(string $state, string $asOf, ?int $cadence, ?int $price = null, ?int $average = null, ?int $offers = null): array
    {
        return [
            'state' => $state, 'current_price' => $price, 'average_price' => $average, 'sold_count' => null, 'open_offers' => $offers,
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => $cadence, 'next_expected_at' => null, 'age_s' => 41, 'verified_at' => null],
        ];
    }

    /** @return array<string, mixed> */
    private static function priceRow(string $classname, string $name, string $state, string $asOf, ?int $cadence, ?int $price = null, ?int $average = null, ?int $offers = null): array
    {
        return ['furni' => self::ref($classname, $name), 'hotel' => 'nl'] + self::head($state, $asOf, $cadence, $price, $average, $offers);
    }

    /** @return array<string, mixed> */
    private static function group(): array
    {
        return [
            'kind' => 'group', 'id' => '3f9c2a7e1b0d4c5a8e6f7a9b2c3d4e5f', 'variant_id' => '3f9c2a7e1b0d4c5a8e6f7a9b2c3d4e5f',
            'furni' => self::ref('throne', 'Troon'), 'hotel' => 'nl', 'price' => 380,
            'representative' => ['offer_id' => '918201177', 'price' => 380, 'since' => '2026-09-28T09:47:20Z'],
            'offer_count' => 12, 'counted_at' => self::SWEEP,
            'first_seen_at' => '2026-09-21T03:12:48Z', 'last_seen_at' => self::SWEEP,
        ];
    }

    /** @return array<string, mixed> */
    private static function listing(string $offerId = '918175534', int $price = 46, int $serial = 399): array
    {
        return [
            'kind' => 'listing', 'id' => $offerId, 'offer_id' => $offerId,
            'furni' => self::ref('wf_ltdproto_act_toggle_state', 'Oude WIRED Reactie'), 'hotel' => 'nl', 'price' => $price,
            'serial' => $serial, 'serial_of' => 720, 'time_left_s' => null,
            'first_seen_at' => '2026-09-13T21:40:48Z', 'last_seen_at' => self::SWEEP, 'gaps' => 0,
        ];
    }

    /**
     * @param array<string, mixed>      $availability
     * @param array<string, mixed>|null $page
     * @param array<string, mixed>      $provenance
     *
     * @return array<string, mixed>
     */
    private static function nearMeta(string $asOf, array $availability, ?array $page, array $provenance = ['default' => 'fact', 'fields' => ['freshness' => 'observed', 'state' => 'derived']]): array
    {
        return array_filter([
            'generated_at' => '2026-09-28T10:11:43Z', 'hotel' => isset($page) ? 'nl' : null,
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 41, 'verified_at' => null],
            'provenance' => $provenance, 'availability' => $availability, 'page' => $page,
        ], static fn(mixed $v): bool => $v !== null);
    }

    /**
     * @param array<string, mixed> $availability
     * @param array<string, mixed> $page
     * @param array<string, mixed> $provenance
     *
     * @return array<string, mixed>
     */
    private static function warmMeta(array $availability, array $page, array $provenance, string $hotel = 'nl', string $asOf = self::SWEEP, int $age = 211, bool $coverage = false): array
    {
        return array_filter([
            'generated_at' => '2026-09-28T10:11:43Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => 420, 'next_expected_at' => '2026-09-28T10:15:12Z', 'age_s' => $age],
            'provenance' => $provenance, 'availability' => $availability,
            'coverage' => $coverage ? ['dataset' => 'ltd_serials', 'hotels' => self::HOTELS, 'since' => '2026-09-16', 'cadence_class' => 'warm'] : null,
            'page' => $page,
        ], static fn(mixed $v): bool => $v !== null);
    }

    private static function notCollected(string $operation, string $hotel, string $detail, string $state = 'not_collected', string $reason = 'grouped-entries-not-collected'): Response
    {
        return self::answer($operation, null, [
            'generated_at' => '2026-09-28T10:11:43Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => self::SWEEP, 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => 420, 'next_expected_at' => '2026-09-28T10:15:12Z', 'age_s' => 211],
            'provenance' => ['default' => 'fact'],
            'availability' => ['state' => $state, 'reason' => $reason, 'detail' => $detail],
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>       $meta
     */
    private static function page(string $operation, array $rows, array $meta): Response
    {
        return self::answer($operation, $rows, $meta);
    }

    /** @param array<string, mixed> $meta */
    private static function answer(string $operation, mixed $data, array $meta): Response
    {
        $warm = in_array($operation, ['market.offers', 'market.ltd', 'furni.market.offers', 'furni.market.serials'], true);
        $batch = $operation === 'furni.market.history';
        $cost = match ($operation) {
            'market.prices', 'market.offers' => 3,
            'market.ltd' => 2,
            default => 1,
        };
        $body = ['data' => $data, 'meta' => $meta];

        return MockResponse::json(200, $body, [
            'X-RateLimit-Cost' => (string) $cost,
            'Cache-Control' => $batch ? self::BATCH : ($warm ? self::WARM : self::NEAR),
            'ETag' => 'W/"'.($warm || $batch ? 'c' : 'm').'-'.md5((string) json_encode($body)).'"',
        ]);
    }
}
