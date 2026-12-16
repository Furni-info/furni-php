<?php

declare(strict_types=1);

namespace FurniClubV2\Fixtures;

use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\BadgeFixtures;
use Furni\Testing\EventFixtures;
use Furni\Testing\HotelFixtures;
use Furni\Testing\InsightFixtures;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\SearchFixtures;
use Furni\Testing\ShopFixtures;
use Furni\Testing\StatsFixtures;
use Furni\Testing\UserFixtures;
use LogicException;

/**
 * Fixture mode: a small in-process stand-in for the Furni.info endpoints this site uses, answering
 * from the sample dataset. It is handed to the SDK as its transport, so every page runs the same
 * SDK code in fixture mode as in live mode. It never touches the network, and live mode never
 * falls back to it.
 *
 * Supported: /furni (filters, sorts, cursors), /furni/search, /furni/upcoming, /furni/categories,
 * /furni/{cn} and its names, recipes and bundles, /bundles, /bundles/{code}, /recipes,
 * /recipes/{output}, /recipes/tables and /recipes/tables/{cn}. Any other request is a programming
 * error and throws, rather than pretending to be an answer.
 *
 * Scenarios for checking the error pages offline: the classname or bundle code `sample_outage`
 * answers 503 (temporarily unavailable), and `sample_down` answers with no response at all.
 *
 * `sample_partial_chair` exists, but its recipes relation answers 503 (for allowPartial()).
 *
 * Search scenarios, for testing autocomplete without live quota (all deterministic):
 * - every search waits 60 ms, and a two-character search waits 600 ms, so typing "dr" then "dra"
 *   quickly produces answers that could arrive in reverse order;
 * - a search containing `slow` waits 2 seconds;
 * - `zzfail` answers 503 (temporarily unavailable);
 * - `zzbusy` answers 429 (rate limited, Retry-After: 5);
 * - `zzburst` answers 429 with Retry-After: 1, `zzflaky` answers 502 and `zzdown` answers nothing:
 *   failures the SDK's interactive profile would retry.
 *
 * `sample_flaky` (a furni) answers 502, for comparing an ordinary page's retries.
 * `sample_garbled` (a furni) answers a detail with its required fields missing: an unreadable answer.
 * On Habbo.com.tr the market log's routes answer 404, as on a deployment where that family is off.
 * With FURNI_CLUB_FIXTURE_LOG set, every request that reaches this stand-in is logged there.
 *
 * The market (S2) is not answered from the sample dataset: those requests go to the SDK's own
 * Furni\Testing\MarketFixtures, which the SDK validates against the contract. See market().
 * Its samples cover only some hotels and items, so everything else is answered "unavailable"
 * (a 503 without Retry-After), never with another hotel's or item's data.
 * `sample_partial_chair`'s book answers 503 too, for a market page that half-loads.
 *
 * Habbos, groups, rooms and achievements (S3), their histories and the activity feed (S4) go to the
 * SDK's Furni\Testing\EventFixtures (which answers UserFixtures' routes too) in the same way: its
 * samples are NL's (DE's activity feed apart), so the other hotels answer "unavailable". See social().
 * A hotel's card, presence and presence history (S5) go to Furni\Testing\HotelFixtures, which
 * samples NL, DE, FI and TR; see hotels(). (The hotel switcher lists Hotel::known(), not /hotels.)
 *
 * Copied from the first fansite (examples/reference-fansite, src/Fixtures) with these search
 * scenarios added. It is test tooling: the pages never refer to it.
 *
 * @phpstan-import-type Item from Dataset
 * @phpstan-import-type Bundle from Dataset
 * @phpstan-import-type Recipe from Dataset
 */
final class FixtureApi
{
    public const HOTELS = ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'];

    private const CACHE = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=14400';

    /** The items MarketFixtures has an item market for. */
    private const MARKET_ITEMS = ['throne', 'hc_chr', 'wf_ltdproto_act_toggle_state'];

    /** The hotel-wide market views MarketFixtures answers: NL's prices, book and LTD registry, FR's (stale) prices, DE's (stale, incomplete) book. */
    private const MARKET_VIEWS = ['nl/prices', 'nl/offers', 'nl/ltd', 'fr/prices', 'de/offers'];

    /** The Habbos UserFixtures has a profile for. */
    private const SAMPLE_HABBOS = [UserFixtures::PUBLIC, UserFixtures::UNCOLLECTED, UserFixtures::UNVISITED, UserFixtures::RECLUSE, UserFixtures::PRIVATE, UserFixtures::ONLINE_UNKNOWN];

    /** The groups UserFixtures has member lists for. */
    private const SAMPLE_GROUPS = [UserFixtures::GROUP, UserFixtures::PARTIAL_GROUP, UserFixtures::UNWALKED_GROUP];

    /** The rooms UserFixtures has a detail or ratings for. */
    private const SAMPLE_ROOMS = [UserFixtures::ROOM, UserFixtures::ROOM_UNDISCOVERED_GROUP, UserFixtures::LOST_ROOM, self::OWNER_NOT_SHOWN_ROOM];

    /** a room served with its owner not shown (owner and owner_card null): UserFixtures::ROOM, renamed. */
    public const OWNER_NOT_SHOWN_ROOM = 'r-hhnl-0a0b0c0d';

    /** A29: an ACH_ code with no level number, so its achievement level is null. */
    private const LEVEL_LESS_BADGE = 'ACH_BuildersClub';

    private readonly MockTransport $market;

    private readonly MockTransport $marketDelta;

    private readonly MockTransport $social;

    private readonly MockTransport $hotels;

    private readonly MockTransport $shop;

    private readonly MockTransport $badges;

    private readonly MockTransport $stats;

    private readonly MockTransport $insights;

    private readonly MockTransport $searches;

    private ?ComposedRoomsSample $composedRooms = null;

    public function __construct(private readonly Dataset $data)
    {
        $this->market = MarketFixtures::transport();
        $this->marketDelta = MarketFixtures::deltaTransport();
        // EventFixtures answers every UserFixtures route too, plus the S4 histories and the activity feed.
        $this->social = EventFixtures::transport();
        $this->hotels = HotelFixtures::transport();
        // The realistic case: no catalogue index has ever been archived, so the tree is flat and unnamed.
        $this->shop = ShopFixtures::transport(indexed: false);
        // Sample mode has art (drawn by render-sample.php); the SDK's art: false fixture, the case until a
        // mirror is held, is tested directly.
        $this->badges = BadgeFixtures::transport(art: true);
        $this->stats = StatsFixtures::transport();
        $this->insights = new MockTransport(InsightFixtures::answer(...));
        $this->searches = SearchFixtures::transport();
    }

    /** @param string|null $composedRoomsFile where the sample's stored composed rooms are kept between requests */
    public static function transport(string $datasetFile, ?string $composedRoomsFile = null): MockTransport
    {
        $api = new self(Dataset::load($datasetFile));
        $api->composedRooms = new ComposedRoomsSample($composedRoomsFile ?? sys_get_temp_dir().'/furni-club-composed-rooms-'.getmypid().'.json');

        // Tests only (FURNI_CLUB_FIXTURE_HOSTILE=1): every name, motto and description the API sends carries markup.
        if (getenv('FURNI_CLUB_FIXTURE_HOSTILE') === '1') {
            return new MockTransport(static fn(Request $request): Response => self::hostile($api($request)));
        }

        return new MockTransport($api);
    }

    /** Items drawn with an animated state in sample mode: an ambient one, and a toggle with an idle still and an active animation. */
    private const ANIMATED_SAMPLES = ['tiki_bflies' => 'ambient', 'easter_c18_dragonflies' => 'ambient', 'paris15_pigeon' => 'ambient', 'rare_fountain' => 'toggle', 'rare_dragonlamp' => 'toggle'];

    /**
     * An item's render metadata (`/furni/{cn}/visual`): its own declared directions, one still state, or the
     * animated samples above. Items whose facts are unknown have no assets (`not_collected`).
     */
    private function visual(string $cn): Response
    {
        $item = $this->data->items[$cn] ?? null;
        if ($item === null) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $behaviour = self::ANIMATED_SAMPLES[$cn] ?? 'static';
        $states = match ($behaviour) {
            'ambient' => [['id' => 0, 'animated' => true, 'frames' => 24, 'loop_ticks' => 48, 'delays_ms' => array_fill(0, 24, 80)]],
            'toggle' => [['id' => 0, 'animated' => false, 'frames' => 1, 'loop_ticks' => 1, 'delays_ms' => [80]], ['id' => 1, 'animated' => true, 'frames' => 12, 'loop_ticks' => 24, 'delays_ms' => array_fill(0, 12, 80)]],
            default => [['id' => 0, 'animated' => false, 'frames' => 1, 'loop_ticks' => 1, 'delays_ms' => [80]]],
        };

        return MockResponse::envelope([
            'classname' => $cn, 'revision' => $item['rev'], 'behaviour' => $behaviour,
            'directions' => $item['dirs'], 'has_animation' => $behaviour !== 'static', 'states' => $states,
            'semantic_states' => ['idle' => 0, 'active' => $behaviour === 'toggle' ? 1 : 0],
            'transitions' => [], 'color_variants' => [], 'sizes' => [32, 64], 'icon' => true, 'tick_ms' => 40,
        ]);
    }

    private function decor(): Response
    {
        $colours = static fn(string ...$ids): array => array_map(static fn(string $id): array => ['id' => $id, 'hex' => '#CCCCCC'], $ids);
        $scenes = [];
        foreach (range(1, 12) as $n) {
            $scenes[] = ['id' => (string) $n, 'label' => 'Scene '.$n, 'layers' => ['landscape_64_'.$n.'_foreground_1'], 'tex_w' => 64, 'tex_h' => 64, 'has_items' => false, 'default_sky' => $n === 8 || $n === 12 ? '6' : '3'];
        }

        return MockResponse::envelope([
            'floor' => [['label' => 'Basic', 'variants' => [['tex' => 'floor_texture_64_0_floor_basic', 'tex_w' => 64, 'tex_h' => 64, 'colors' => $colours('106', '107', '109', '110')]]]],
            'wall' => [['label' => 'Plain', 'variants' => [['tex' => 'wall_texture_64_0_wall_plain', 'tex_w' => 64, 'tex_h' => 64, 'colors' => $colours('105', '108', '109', '110')]]]],
            'landscape' => ['skies' => [['id' => '3', 'label' => 'Sky 3', 'tex' => 'landscape_64_background_3', 'hex' => '#6FA8DC'], ['id' => '6', 'label' => 'Sky 6', 'tex' => 'landscape_64_background_6', 'hex' => '#1B1B3A']], 'scenes' => $scenes, 'sprites' => []],
        ]);
    }

    /** An item whose asking price never moved: the price history's range is zero. */
    public const FLAT_PRICE_ITEM = 'sample_flat_price';

    /** The same history with every asking price at 5 credits. */
    private static function flatten(Response $response): Response
    {
        $json = json_decode($response->body, true);
        if (! is_array($json) || ! is_array($json['data'] ?? null) || ! is_array($json['data']['points'] ?? null)) {
            return $response;
        }
        $points = [];
        foreach ($json['data']['points'] as $point) {
            if (is_array($point) && ($point['min_price'] ?? null) !== null) {
                $point['min_price'] = 5;
                $point['max_price'] = 5;
            }
            $points[] = $point;
        }
        $json['data']['points'] = $points;

        return new Response($response->status, $response->headers, (string) json_encode($json), $response->request);
    }

    /** What a hostile name looks like: it closes an attribute and a tag, opens a script, and has a quote and an ampersand. */
    public const HOSTILE = '"><script>alert(1)</script>&\'';

    /** The same answer with markup in every text field a visitor chooses or the hotel lets them choose. */
    private static function hostile(Response $response): Response
    {
        $json = json_decode($response->body, true);
        if (! is_array($json)) {
            return $response;
        }
        $text = ['name', 'name_hotel', 'motto', 'description', 'title', 'label', 'text'];
        $walk = static function (mixed $value, ?string $key = null) use (&$walk, $text): mixed {
            if (is_array($value)) {
                foreach ($value as $k => $v) {
                    $value[$k] = $walk($v, is_string($k) ? $k : null);
                }

                return $value;
            }

            return is_string($value) && $value !== '' && in_array($key, $text, true) ? self::HOSTILE.$value : $value;
        };

        return new Response($response->status, $response->headers, (string) json_encode($walk($json)), $response->request);
    }

    public function __invoke(Request $request): Response
    {
        $path = (string) parse_url($request->url, PHP_URL_PATH);
        $path = (string) preg_replace('~^.*/v1~', '', $path);
        $q = MockTransport::queryOf($request);
        if ($path === '/erasures') {
            return (new ErasuresSample())->send($request);
        }
        if ($this->composedRooms !== null && preg_match('~^/rooms/composed(?:/|$)~', $path) === 1) {
            return $this->composedRooms->send($request, $path);
        }
        $hotel = isset($q['hotel']) && in_array($q['hotel'], self::HOTELS, true) ? $q['hotel'] : null;

        // Tests can count what reaches the "API" (FURNI_CLUB_FIXTURE_LOG): one line per dispatch.
        $log = getenv('FURNI_CLUB_FIXTURE_LOG');
        if (is_string($log) && $log !== '') {
            file_put_contents($log, $request->method.' '.$path.'?'.http_build_query($q)."\n", FILE_APPEND | LOCK_EX);
        }

        // Retryable failures: a gateway error, and no response at all.
        if (str_contains($path, 'sample_flaky') || ($path === '/furni/search' && str_contains($q['q'] ?? '', 'zzflaky'))) {
            return MockResponse::problem(502, 'bad-gateway', 'Fixture scenario: a gateway hiccup.');
        }
        if ($path === '/furni/search' && str_contains($q['q'] ?? '', 'zzdown')) {
            throw new TransportException('Fixture scenario: no response.', $request, ['type' => 'fixture']);
        }

        // An answer the SDK can't use: a furni detail with its required fields missing, as a live badge
        // list had once (a required field null). The SDK throws UnexpectedResponseException.
        if ($path === '/furni/sample_garbled') {
            return MockResponse::envelope(['classname' => 'sample_garbled'], MockResponse::meta());
        }

        // A furni that exists, but whose crafting relation fails: for allowPartial() pages.
        if (str_contains($path, '/sample_partial_chair/recipes')) {
            return MockResponse::problem(503, 'temporarily-unavailable', 'Fixture scenario: recipes are resting.');
        }
        if (str_contains($path, '/sample_partial_chair/market/offers')) {
            return MockResponse::problem(503, 'temporarily-unavailable', 'Fixture scenario: the book is resting.');
        }
        foreach (['sample_outage', 'sample_down'] as $scenario) {
            if (str_contains($path, $scenario)) {
                return $scenario === 'sample_outage'
                    ? MockResponse::problem(503, 'temporarily-unavailable', 'Fixture scenario: Furni.info is resting.')
                    : throw new TransportException('Fixture scenario: no response.', $request, ['type' => 'fixture']);
            }
        }

        // The room decor catalogue: keyless and global; a small sample of it.
        if ($path === '/render/room/decor') {
            return $this->decor();
        }

        // Hotel-wide search, badge search and similar items: the SDK's own SearchFixtures (its scenarios by text:
        // SearchFixtures::NO_MATCH, ONE_KIND_TIMES_OUT, ALL_KINDS_FAIL).
        if (preg_match('~^/hotels/[^/]+/search$|^/badges/search$|^/furni/[^/]+/similar$~', $path)) {
            return $this->searches->send($request);
        }

        // Historical insights: InsightFixtures answers by hotel: nl complete, fr incomplete with credits,
        // de stale or empty, es stale boards.
        if (preg_match('~^/hotels/([^/]+)/(?:market/stats|insights/(?:deals|trending|volume))$~', $path, $m)) {
            // FI: a deployment that doesn't serve these routes at all (as a deployment did before they shipped): a 404 about the route.
            if ($m[1] === 'fi') {
                return MockResponse::problem(404, 'not-found', 'Fixture scenario: this deployment does not serve the insights.');
            }

            return $this->insights->send($request);
        }
        if (preg_match('~^/(?:hotels|furni)/[^/]+/market(?:/|$)~', $path)) {
            return $this->market($request, $path, $q);
        }
        if (preg_match('~^/hotels/([^/]+)/(?:users|groups|rooms|achievements|activity)(?:/|$)~', $path, $m)) {
            return $this->social($request, $m[1], $path);
        }
        // The shop (S9): ShopFixtures answers NL, and every other hotel with its own not_covered answer.
        // Its 404 for a page id outside the publication is the sample of a renumbered page.
        // Badges (S7): BadgeFixtures answers every hotel; its 404 is "no such badge".
        if (preg_match('~^/badges(?:/|$)~', $path)) {
            if (str_starts_with($path, '/badges/'.self::LEVEL_LESS_BADGE)) {
                return $this->levelLessAchievementBadge($request);
            }

            return $this->badges->send($request);
        }
        // Wear statistics and insights (S7 leaderboards; S8 movers): StatsFixtures answers every hotel; its 404 is "no
        // such item" or "no such board". The catalogue's own /clothing stays on the dataset.
        if (preg_match('~^/clothing/(?:popular|[^/]+/(?:popularity|colors|wearers))$|^/hotels/[^/]+/insights/~', $path)) {
            return $this->stats->send($request);
        }
        if (preg_match('~^/hotels/[^/]+/shop(?:/|$)~', $path)) {
            return $this->shop->send($request);
        }
        if (preg_match('~^/hotels(?:/[^/]+(?:/presence(?:/history)?)?)?$~', $path)) {
            return $this->hotels($request, $path);
        }

        return match (true) {
            $path === '/furni' => $this->catalogue($q, $hotel),
            $path === '/furni/search' => $this->search($q, $hotel),
            $path === '/furni/upcoming' => $this->upcoming($q, $hotel),
            $path === '/furni/categories' => $this->categories($hotel),
            (bool) preg_match('~^/furni/([^/]+)$~', $path, $m) => $this->furni(rawurldecode($m[1]), $hotel),
            (bool) preg_match('~^/furni/([^/]+)/visual$~', $path, $m) => $this->visual(rawurldecode($m[1])),
            (bool) preg_match('~^/furni/([^/]+)/names$~', $path, $m) => $this->names(rawurldecode($m[1])),
            (bool) preg_match('~^/furni/([^/]+)/recipes$~', $path, $m) => $this->furniRecipes(rawurldecode($m[1]), $hotel),
            (bool) preg_match('~^/furni/([^/]+)/bundles$~', $path, $m) => $this->furniBundles(rawurldecode($m[1]), $q, $hotel),
            $path === '/bundles' => $this->bundles($q, $hotel),
            (bool) preg_match('~^/bundles/([^/]+)$~', $path, $m) => $this->bundle(rawurldecode($m[1]), $hotel),
            $path === '/recipes' => $this->recipes($q, $hotel),
            $path === '/recipes/tables' => $this->tables($q, $hotel),
            (bool) preg_match('~^/recipes/tables/([^/]+)$~', $path, $m) => $this->table(rawurldecode($m[1]), $q, $hotel),
            (bool) preg_match('~^/recipes/([^/]+)$~', $path, $m) => $this->recipe(rawurldecode($m[1]), $hotel),
            default => throw new LogicException("Fixture mode does not serve {$request->method} {$path}. Add it to FixtureApi, or use live mode."),
        };
    }

    /**
     * BadgeFixtures has no level-less achievement badge, so ACH_BuildersClub is ACH_Login1's answer
     * (detail or owners) with the code renamed and the achievement's level null, as A29 serves it.
     */
    private function levelLessAchievementBadge(Request $request): Response
    {
        $answer = $this->badges->send(new Request($request->method, str_replace(self::LEVEL_LESS_BADGE, BadgeFixtures::LOGIN, $request->url), $request->headers, $request->operation));
        $body = json_decode($answer->body, true);
        if ($answer->status !== 200 || ! is_array($body)) {
            return $answer;
        }
        $rewrite = static function (mixed $value) use (&$rewrite): mixed {
            if (! is_array($value)) {
                return $value === BadgeFixtures::LOGIN ? self::LEVEL_LESS_BADGE : $value;
            }
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = $key === 'achievement' && is_array($item) ? ['base' => self::LEVEL_LESS_BADGE, 'level' => null] : $rewrite($item);
            }

            return $out;
        };

        return new Response($answer->status, $answer->headers, (string) json_encode($rewrite($body), JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    // ---- market (S2): the SDK's MarketFixtures --------------------------------------------

    /**
     * A market request, answered by Furni\Testing\MarketFixtures:
     * - NL prices with `changed_since` (a watch() poll) or `state=expired` (watch()->expired()) come
     *   from its delta sequence; every other prices request from its default answers. The site's first
     *   watermark is its page's as_of minus 60 s, which is the sequence's DELTA_W0.
     * - An item's book and serials exist only for NL (MarketFixtures answers them for NL whatever
     *   the hotel asked), so other hotels answer "unavailable"; the one exception is the LTD's DE
     *   book, which is its stale and incomplete sample.
     * - throne's book is its grouped variants. hc_chr's book is "not collected" (grouped entries),
     *   the answer the API still gives where it doesn't hold an ordinary item's offers.
     * - An item with no market sample is "unavailable" if the sample catalogue has it, and 404 if
     *   it exists nowhere in fixture mode.
     *
     * @param array<string, string> $q
     */
    private function market(Request $request, string $path, array $q): Response
    {
        // The market log (S8a): MarketFixtures answers it on every hotel, with each hotel's state
        // (lagging, incomplete, not collected); its 404 is "no such item". Except on Habbo.com.tr,
        // whose log routes answer 404 as a deployment does while the market_events family is off
        // (seen on a live deployment).
        if (preg_match('~^/(?:hotels/([^/]+)|furni/[^/]+)/market/events$~', $path, $m)) {
            if (($m[1] ?? '') === 'tr' || ($q['hotel'] ?? '') === 'tr') {
                return MockResponse::problem(404, 'not-found', 'Fixture scenario: the market log family is switched off here.');
            }

            return $this->market->send($request);
        }
        if (preg_match('~^/hotels/([^/]+)/market/(\w+)$~', $path, $m)) {
            if (! in_array($m[1].'/'.$m[2], self::MARKET_VIEWS, true)) {
                return $this->noMarketSample("{$m[1]} {$m[2]}");
            }
            $delta = $m[1].'/'.$m[2] === 'nl/prices' && (isset($q['changed_since']) || ($q['state'] ?? null) === 'expired');

            return ($delta ? $this->marketDelta : $this->market)->send($request);
        }
        if (! preg_match('~^/furni/([^/]+)/market(/\w+)?$~', $path, $m)) {
            return $this->noMarketSample($path);
        }
        $cn = rawurldecode($m[1]);
        // The price history (S8): MarketFixtures answers every item and hotel with its own state
        // (stale FR, not collected TR, hc_chr and chair_norja not observed; chair_norja daily: no
        // activity) and its 404.
        if ($cn === self::FLAT_PRICE_ITEM) {
            $response = $this->market->send(new Request($request->method, str_replace('/furni/'.self::FLAT_PRICE_ITEM.'/', '/furni/throne/', $request->url), $request->headers, $request->operation, $request->requiresKey, $request->profile, $request->deadline, $request->connectTimeout, $request->timeout, $request->cacheMode, $request->callId, $request->body));

            // An item whose asking price never moved (a limited item sells at one price): throne's answers, with
            // every hourly price held at 5 credits, so the history's range is zero.
            return ($m[2] ?? '') === '/history' ? self::flatten($response) : $response;
        }
        if (($m[2] ?? '') === '/history') {
            return $this->market->send($request);
        }
        // The SDK samples a daily history for chair_daily only. Its page's other parts (price, book,
        // changes) are throne's, so the page renders; only the history is the item's own.
        if ($cn === MarketFixtures::DAILY_ITEM) {
            return $this->market->send(new Request($request->method, str_replace('/furni/'.MarketFixtures::DAILY_ITEM.'/', '/furni/throne/', $request->url), $request->headers, $request->operation, $request->requiresKey, $request->profile, $request->deadline, $request->connectTimeout, $request->timeout, $request->cacheMode, $request->callId, $request->body));
        }
        if (! in_array($cn, self::MARKET_ITEMS, true)) {
            return isset($this->data->items[$cn]) || str_starts_with($cn, 'sample_')
                ? $this->noMarketSample($path)
                : MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        // The LTD's DE book is the stale, incomplete one; every other book and serials list is NL's.
        $deBook = $cn === 'wf_ltdproto_act_toggle_state' && ($m[2] ?? '') === '/offers' && ($q['hotel'] ?? null) === 'de';
        if (isset($m[2]) && ($q['hotel'] ?? null) !== 'nl' && ! $deBook) {
            return $this->noMarketSample($path.' on '.($q['hotel'] ?? 'no hotel'));
        }
        // hc_chr keeps the "not collected" sample: groups are served, but that answer still exists.
        if ($cn === 'hc_chr' && ($m[2] ?? '') === '/offers') {
            return MarketFixtures::itemBookNotCollected();
        }

        return $this->market->send($request);
    }

    // ---- Habbos, groups, rooms and achievements (S3): the SDK's UserFixtures ----------------

    /**
     * A Habbo, group, room or achievement request, answered by Furni\Testing\UserFixtures. Every
     * sample is NL's, so another hotel answers "unavailable", never NL's Habbos under its name.
     * On NL, an id UserFixtures doesn't know is its 404, as the API's would be; but a part of a
     * Habbo it knows (an outfit, a list) that it has no sample for is "unavailable", because the
     * real API never answers 404 for a part of a Habbo who exists. The same for a sample group.
     */
    private function social(Request $request, string $hotel, string $path): Response
    {
        if ($path === '/hotels/nl/rooms/'.self::OWNER_NOT_SHOWN_ROOM) {
            $body = json_decode(UserFixtures::room()->body, true);
            if (is_array($body) && is_array($body['data'] ?? null)) {
                $body['data'] = ['room_id' => self::OWNER_NOT_SHOWN_ROOM, 'owner' => null, 'owner_card' => null] + $body['data'];

                return MockResponse::json(200, $body);
            }
        }
        // The fixtures answer exact paths only, so asking for another hotel never returns NL's data;
        // what they don't sample there is "unavailable", as a real hotel's answer would never be a 404.
        $response = $this->social->send($request);
        if ($response->status === 404 && ($hotel !== 'nl' || $this->isUnsampledPart($path))) {
            return $this->noSample($path);
        }

        return $response;
    }

    /**
     * A 404 UserFixtures gives for something that exists in its own samples: a sample Habbo's part
     * (an outfit, a list), a sample group or its members, a sample room's ratings. A lost room's own
     * 404 is the sample, so it stays.
     */
    private function isUnsampledPart(string $path): bool
    {
        if (! preg_match('~^/hotels/nl/(users|groups|rooms)/([^/]+)(/.+)?$~', $path, $m)) {
            return false;
        }
        $id = rawurldecode($m[2]);
        $part = $m[3] ?? '';

        return match ($m[1]) {
            'users' => $part !== '' && in_array($id, self::SAMPLE_HABBOS, true),
            'groups' => in_array($id, self::SAMPLE_GROUPS, true),
            default => $part !== '' && in_array($id, self::SAMPLE_ROOMS, true),
        };
    }

    // ---- hotels and presence (S5): the SDK's HotelFixtures ------------------------------------

    /**
     * A hotel's card, presence or presence history, answered by Furni\Testing\HotelFixtures. What it
     * has no sample for (a hotel's card it doesn't sample, DE's history) is "unavailable", never
     * another hotel's answer: every hotel code is a real hotel, so a 404 would be untrue.
     */
    private function hotels(Request $request, string $path): Response
    {
        $response = $this->hotels->send($request);

        return $response->status === 404 ? $this->noSample($path) : $response;
    }

    /** What fixture mode cannot answer truthfully: "unavailable", never someone else's data. No Retry-After, so the SDK doesn't wait. */
    private function noSample(string $what): Response
    {
        return MockResponse::problem(503, 'temporarily-unavailable', "Fixture mode has no sample for {$what}.");
    }

    /** The market's "unavailable". */
    private function noMarketSample(string $what): Response
    {
        return MockResponse::problem(503, 'temporarily-unavailable', "Fixture mode has no market sample for {$what}.");
    }

    // ---- furni ------------------------------------------------------------------------------

    /** @param array<string, string> $q */
    private function catalogue(array $q, ?string $hotel): Response
    {
        $rows = array_filter($this->data->items, fn(array $i): bool => $this->carried($i, $hotel) && $this->matches($i, $q, $hotel));

        $sort = $q['sort'] ?? 'classname';
        $desc = str_starts_with($sort, '-');
        $key = ltrim($sort, '-');
        $direction = $desc ? -1 : 1;
        usort($rows, function (array $a, array $b) use ($key, $hotel, $direction): int {
            if ($key === 'release' && ($a['year'] === null) !== ($b['year'] === null)) {
                return $a['year'] === null ? 1 : -1;   // unknown years last, in either direction
            }
            $cmp = match ($key) {
                'name' => strcmp(mb_strtolower($this->name($a, $hotel)[0]), mb_strtolower($this->name($b, $hotel)[0])),
                'release' => $a['year'] <=> $b['year'],
                'revision' => $a['rev'] <=> $b['rev'],
                'classname' => strcmp($a['cn'], $b['cn']),
                default => 0,
            };

            return $cmp !== 0 ? $cmp * $direction : strcmp($a['cn'], $b['cn']);
        });

        $page = $this->slice($rows, $q, 50, 500, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok(array_map(fn(array $i): array => $this->summary($i, $hotel), $page['rows']), $hotel, page: $page['meta']);
    }

    /**
     * The `/furni` filters: each one given must hold.
     *
     * @param Item                  $i
     * @param array<string, string> $q
     */
    private function matches(array $i, array $q, ?string $hotel): bool
    {
        $is = static fn(string $key, bool $value): bool => ! isset($q[$key]) || ($q[$key] === 'true') === $value;

        return (! isset($q['category']) || $i['category'] === $q['category'])
            && (! isset($q['line']) || $i['line'] === $q['line'])
            && (! isset($q['type']) || $i['type'] === $q['type'])
            && (! isset($q['release_year']) || (string) $i['year'] === $q['release_year'])
            && (! isset($q['q']) || str_contains(mb_strtolower($this->name($i, $hotel)[0].' '.$i['cn']), mb_strtolower($q['q'])))
            && $is('rare', $i['rare']) && $is('ltd', $i['ltd']) && $is('nft', false)
            && $is('tradeable', $this->tradeable($i)) && $is('released', ! $i['upcoming']);
    }

    /** @param array<string, string> $q */
    private function search(array $q, ?string $hotel): Response
    {
        $term = mb_strtolower(trim($q['q'] ?? ''));
        if (mb_strlen($term) < 2) {
            return MockResponse::problem(400, 'invalid-parameter', 'q must be at least 2 characters.', ['errors' => [['parameter' => 'q', 'reason' => 'too-short']]]);
        }
        usleep(match (true) {
            str_contains($term, 'slow') => 2_000_000,
            mb_strlen($term) === 2 => 600_000,
            default => 60_000,
        });
        if (str_contains($term, 'zzfail')) {
            return MockResponse::problem(503, 'temporarily-unavailable', 'Fixture scenario: search is resting.');
        }
        if (str_contains($term, 'zzbusy')) {
            return MockResponse::problem(429, 'rate-limit-exceeded', 'Fixture scenario: too many searches.', ['layer' => 'burst'], ['Retry-After' => '5']);
        }
        if (str_contains($term, 'zzburst')) {
            // Short enough that the SDK's interactive profile would wait and retry once.
            return MockResponse::problem(429, 'rate-limit-exceeded', 'Fixture scenario: a short burst limit.', ['layer' => 'burst'], ['Retry-After' => '1']);
        }
        $matches = [];
        foreach ($this->data->items as $item) {
            $best = [0.0, $item['cn']];
            foreach ([...array_values($item['names']), $item['cn']] as $candidate) {
                similar_text($term, mb_strtolower($candidate), $percent);
                $score = str_contains(mb_strtolower($candidate), $term) ? max(0.6, $percent / 100) : $percent / 100;
                if ($score > $best[0]) {
                    $best = [$score, $candidate];
                }
            }
            if ($best[0] >= 0.45) {
                $matches[] = $this->summary($item, $hotel) + ['score' => round($best[0], 2), 'matched_name' => $best[1]];
            }
        }
        usort($matches, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        $limit = min(25, max(1, (int) ($q['limit'] ?? 15)));

        return $this->ok(array_slice($matches, 0, $limit), $hotel);
    }

    /** @param array<string, string> $q */
    private function upcoming(array $q, ?string $hotel): Response
    {
        $rows = array_values(array_filter($this->data->items, fn(array $i): bool => $i['upcoming'] && $this->carried($i, $hotel)));
        usort($rows, static fn(array $a, array $b): int => strcmp($b['seen'], $a['seen']));
        $page = $this->slice($rows, $q, 50, 200, false);
        if ($page instanceof Response) {
            return $page;
        }
        $data = array_map(fn(array $i): array => $this->summary($i, $hotel) + ['discovered_at' => $i['seen'], 'color_count' => 0], $page['rows']);

        return $this->ok($data, $hotel, page: $page['meta'], coverage: $this->coverage('shop', "'never in shop' is judged against the NL catalogue only."));
    }

    private function categories(?string $hotel): Response
    {
        $counts = [];
        foreach ($this->data->items as $item) {
            if ($this->carried($item, $hotel)) {
                $counts[$item['category']] = ($counts[$item['category']] ?? 0) + 1;
            }
        }
        ksort($counts);
        $rows = [];
        foreach ($counts as $category => $count) {
            $rows[] = ['category' => $category, 'item_count' => $count];
        }

        return $this->ok($rows, $hotel);
    }

    private function furni(string $cn, ?string $hotel): Response
    {
        if ($cn === 'sample_unreleased') {
            // an item not released yet has no published name. It is the throne's answer without one.
            $response = $this->furni('throne', $hotel);
            $body = json_decode($response->body, true);
            if (is_array($body) && is_array($body['data'] ?? null)) {
                $body['data']['classname'] = $cn;
                $body['data']['name'] = null;
                $body['data']['name_hotel'] = null;
                $body['data']['description'] = null;

                return MockResponse::json(200, $body);
            }

            return $response;
        }
        $item = $this->data->items[$cn] ?? null;
        if ($item === null) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        [$name, $nameHotel] = $this->name($item, $hotel);
        $isTable = $this->isTable($cn);
        $data = [
            'classname' => $cn,
            'name' => $name,
            'name_hotel' => $nameHotel,
            'description' => $item['desc'][$nameHotel] ?? null,
            'type' => $item['type'],
            'category' => $item['category'],
            'line' => $item['line'],
            'revision' => $item['rev'],
            'capabilities' => [
                'tradeable' => $this->tradeable($item), 'rare' => $item['rare'], 'ltd' => $item['ltd'], 'nft' => false,
                'wall_item' => $item['type'] === 'wall', 'crackable' => false, 'dropped_from_crackable' => false,
                'craftable' => $this->recipesWhere(static fn(array $r): bool => $r['output'] === $cn) !== [],
                'crafting_table' => $isTable,
                'crafting_ingredient' => $this->recipesWhere(static fn(array $r): bool => in_array($cn, array_column($r['ingredients'], 0), true)) !== [],
                'in_bundles' => $this->bundlesContaining($cn) !== [],
                'has_revisions' => $item['revs'] > 1, 'has_visual' => ! $item['factsUnknown'], 'is_clothing' => false,
            ],
            'catalog' => [
                'list_price' => $item['price'] === null ? null : ['credits' => $item['price'][0] ?? 0, 'diamonds' => $item['price'][1] ?? 0, 'duckets' => $item['price'][2] ?? 0, 'nft' => null],
                'acquisition' => $item['rare'] ? 'rare' : ($item['upcoming'] ? 'unknown' : 'shop'),
                'release_year' => $item['year'],
                'is_rare' => $item['rare'], 'is_tradeable' => $this->tradeable($item), 'is_nft' => false, 'is_ltd' => $item['ltd'],
            ],
            'facts' => $item['factsUnknown'] ? null : [
                'dimensions' => ['x' => (int) ($item['dims'][0] ?? 1), 'y' => (int) ($item['dims'][1] ?? 1), 'z' => $item['dims'][2] ?? 1.0],
                'behaviours' => ['sit' => $item['sit'], 'lay' => false, 'stand' => $item['stand'], 'stack' => false, 'declared' => ['sit' => true, 'lay' => true, 'stand' => true, 'stack' => true]],
                'directions' => $item['type'] === 'wall' ? null : $item['dirs'],
                'special_type' => null,
                'logic_type' => 'furniture_basic',
            ],
            'observations' => ['first_seen_at' => $item['seen'], 'revision_count' => $item['revs'], 'latest_revision_at' => $item['revs'] > 1 ? '2019-04-02T00:00:00Z' : null],
            'hotels' => array_values(array_filter(self::HOTELS, fn(string $h): bool => $this->carried($item, $h))),
        ];
        $availability = $item['factsUnknown']
            ? ['state' => 'available', 'groups' => ['facts' => ['state' => 'not_collected', 'reason' => 'assets-not-extracted']]]
            : ['state' => 'available'];

        return $this->ok($data, $hotel, availability: $availability);
    }

    private function names(string $cn): Response
    {
        $item = $this->data->items[$cn] ?? null;
        if ($item === null) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $rows = [];
        foreach (self::HOTELS as $i => $h) {
            if (! $this->carried($item, $h)) {
                continue;
            }
            $rows[] = [
                'hotel' => $h,
                'furni_id' => 1000 + crc32($cn.$h) % 50000,
                'name' => $item['names'][$h] ?? null,
                'description' => $item['desc'][$h] ?? null,
                'observed_at' => $this->data->asOf,
            ];
        }

        return $this->ok(['classname' => $cn, 'names' => $rows], null);
    }

    private function furniRecipes(string $cn, ?string $hotel): Response
    {
        if (! isset($this->data->items[$cn])) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $asOutput = $this->recipesWhere(static fn(array $r): bool => $r['output'] === $cn);
        $asIngredient = $this->recipesWhere(static fn(array $r): bool => in_array($cn, array_column($r['ingredients'], 0), true));
        $table = $this->recipesWhere(static fn(array $r): bool => $r['table'] === $cn);
        $data = [
            'furni' => $this->ref($cn, $hotel),
            'craftable' => $asOutput !== [],
            'is_ingredient' => $asIngredient !== [],
            'is_table' => $this->isTable($cn),
            'as_output' => $this->contextRecipes($asOutput, $hotel),
            'as_ingredient' => $this->contextRecipes($asIngredient, $hotel),
            'table_recipes' => $this->contextRecipes($table, $hotel),
        ];
        $empty = $asOutput === [] && $asIngredient === [] && $table === [];

        return $this->ok($data, $hotel, availability: $empty ? ['state' => 'known_empty', 'reason' => 'no-crafting-relations'] : ['state' => 'available'], coverage: $this->recipeCoverage());
    }

    /** @param array<string, string> $q */
    private function furniBundles(string $cn, array $q, ?string $hotel): Response
    {
        if (! isset($this->data->items[$cn])) {
            return MockResponse::problem(404, 'not-found', "No furni with classname $cn.");
        }
        $rows = [];
        $exclusive = false;
        foreach ($this->bundlesContaining($cn) as $bundle) {
            foreach ($bundle['items'] as [$itemCn, $quantity, $isExclusive]) {
                if ($itemCn === $cn) {
                    $exclusive = $exclusive || $isExclusive;
                    $rows[] = [
                        'bundle' => ['kind' => 'bundle', 'id' => $bundle['code']],
                        'name' => $this->bundleName($bundle, $hotel),
                        'quantity' => $quantity,
                        'furni_count' => count($bundle['items']),
                        'price' => $this->bundlePrice($bundle),
                        'exclusive_count' => count(array_filter($bundle['items'], static fn(array $e): bool => $e[2])),
                        'first_release_seen_at' => $bundle['first'],
                    ];
                }
            }
        }
        $page = $this->slice($rows, $q, 200, 200, false);
        if ($page instanceof Response) {
            return $page;
        }
        $data = ['furni' => $this->ref($cn, $hotel), 'bundle_exclusive' => $exclusive, 'bundle_count' => count($rows), 'bundles' => $page['rows']];

        return $this->ok($data, $hotel, page: $page['meta'], availability: $rows === [] ? ['state' => 'known_empty', 'reason' => 'not-in-any-bundle'] : ['state' => 'available'], coverage: $this->bundleCoverage());
    }

    // ---- bundles ----------------------------------------------------------------------------

    /** @param array<string, string> $q */
    private function bundles(array $q, ?string $hotel): Response
    {
        $rows = $this->data->bundles;
        if (isset($q['in_shop'])) {
            $rows = array_filter($rows, static fn(array $b): bool => $b['inShop'] === ($q['in_shop'] === 'true'));
        }
        if (isset($q['exclusive'])) {
            $rows = array_filter($rows, static fn(array $b): bool => (array_filter($b['items'], static fn(array $e): bool => $e[2]) !== []) === ($q['exclusive'] === 'true'));
        }
        if (isset($q['contains'])) {
            $rows = array_filter($rows, static fn(array $b): bool => in_array($q['contains'], array_column($b['items'], 0), true));
        }
        $sort = $q['sort'] ?? '-first_release';
        $key = ltrim($sort, '-');
        $rows = array_values($rows);
        usort($rows, function (array $a, array $b) use ($key, $hotel): int {
            $cmp = match ($key) {
                'name' => strcmp($this->bundleName($a, $hotel), $this->bundleName($b, $hotel)),
                'price' => ($a['price'][0] ?? PHP_INT_MAX) <=> ($b['price'][0] ?? PHP_INT_MAX),
                'first_release' => strcmp($a['first'] ?? '', $b['first'] ?? ''),
                default => 0,
            };

            return $cmp !== 0 ? $cmp : strcmp($a['code'], $b['code']);
        });
        if (str_starts_with($sort, '-')) {
            $rows = array_reverse($rows);
        }
        $page = $this->slice($rows, $q, 50, 200, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok(array_map(fn(array $b): array => $this->bundleSummary($b, $hotel), $page['rows']), $hotel, page: $page['meta'], coverage: $this->bundleCoverage());
    }

    private function bundle(string $code, ?string $hotel): Response
    {
        $bundle = $this->data->bundles[$code] ?? null;
        if ($bundle === null) {
            return MockResponse::problem(404, 'not-found', "No bundle with code $code.");
        }
        $items = [];
        $priced = 0;
        $total = 0;
        $tradeable = 0;
        foreach ($bundle['items'] as [$cn, $quantity, $exclusive]) {
            $price = $hotel === null ? null : ($this->data->prices[$hotel][$cn] ?? null);
            $items[] = ['furni' => $this->ref($cn, $hotel), 'quantity' => $quantity, 'is_exclusive' => $exclusive, 'price' => $price];
            $tradeable++;
            if ($price !== null) {
                $priced++;
                $total += $price * $quantity;
            }
        }
        $data = $this->bundleSummary($bundle, $hotel);
        $data['description'] = $bundle['desc'][$hotel ?? 'com'] ?? null;
        $data['items'] = $items;
        $data['releases'] = $bundle['first'] === null ? [] : array_values(array_unique([$bundle['first'], $bundle['latest'] ?? $bundle['first']]));
        $data['releases'] = array_map(static fn(string $at): array => ['timing' => ['detected_at' => $at, 'occurred_at' => null, 'basis' => 'first_sighting', 'earliest' => null, 'latest' => $at], 'badge' => null], $data['releases']);
        if ($hotel !== null) {
            $data['valuation'] = ['hotel' => $hotel, 'total_value' => $priced === 0 ? null : $total, 'complete' => $priced === $tradeable, 'priced_items' => $priced];
        }

        return $this->ok($data, $hotel, coverage: $this->bundleCoverage());
    }

    // ---- recipes ----------------------------------------------------------------------------

    /** @param array<string, string> $q */
    private function recipes(array $q, ?string $hotel): Response
    {
        $rows = $this->recipesWhere(static fn(array $r): bool => (! isset($q['table']) || $r['table'] === $q['table'])
            && (! isset($q['output']) || $r['output'] === $q['output'])
            && (! isset($q['ingredient']) || in_array($q['ingredient'], array_column($r['ingredients'], 0), true)));
        $key = $q['sort'] ?? 'output';
        usort($rows, static fn(array $a, array $b): int => $key === 'table' ? strcmp($a['table'], $b['table']) : strcmp($a['output'], $b['output']));
        $page = $this->slice($rows, $q, 50, 500, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok(array_map(fn(array $r): array => $this->recipeSummary($r, $hotel), $page['rows']), $hotel, page: $page['meta'], coverage: $this->recipeCoverage());
    }

    private function recipe(string $output, ?string $hotel): Response
    {
        $all = $this->recipesWhere(static fn(array $r): bool => $r['output'] === $output);
        if ($all === []) {
            return MockResponse::problem(404, 'not-found', "No recipe makes $output.");
        }
        $data = $this->recipeSummary($all[0], $hotel);
        $data['alternatives'] = array_map(fn(array $r): array => $this->recipeSummary($r, $hotel), array_slice($all, 1));

        return $this->ok($data, $hotel, coverage: $this->recipeCoverage());
    }

    /** @param array<string, string> $q */
    private function tables(array $q, ?string $hotel): Response
    {
        $tables = array_values(array_unique([...array_column($this->data->recipes, 'table'), ...$this->data->unreadTables]));
        sort($tables);
        $rows = array_map(function (string $cn) use ($hotel): array {
            $recipes = $this->recipesWhere(static fn(array $r): bool => $r['table'] === $cn);

            return ['table' => $this->ref($cn, $hotel), 'recipe_count' => count($recipes), 'output_count' => count(array_unique(array_column($recipes, 'output')))];
        }, $tables);
        $page = $this->slice($rows, $q, 50, 200, true);
        if ($page instanceof Response) {
            return $page;
        }

        return $this->ok($page['rows'], $hotel, page: $page['meta'], coverage: $this->recipeCoverage());
    }

    /** @param array<string, string> $q */
    private function table(string $cn, array $q, ?string $hotel): Response
    {
        if (! $this->isTable($cn)) {
            return MockResponse::problem(404, 'not-found', "$cn is not a crafting table.");
        }
        $recipes = $this->recipesWhere(static fn(array $r): bool => $r['table'] === $cn);
        $page = $this->slice($recipes, $q, 50, 200, true);
        if ($page instanceof Response) {
            return $page;
        }
        $data = ['table' => $this->ref($cn, $hotel), 'recipe_count' => count($recipes), 'recipes' => array_map(fn(array $r): array => $this->recipeSummary($r, $hotel), $page['rows'])];
        $unread = in_array($cn, $this->data->unreadTables, true);

        return $this->ok($data, $hotel, page: $page['meta'], availability: $unread ? ['state' => 'known_empty', 'reason' => 'recipes-not-read'] : ['state' => 'available'], coverage: $this->recipeCoverage());
    }

    // ---- shared -----------------------------------------------------------------------------

    /** @param Item $item */
    private function carried(array $item, ?string $hotel): bool
    {
        return $hotel === null || (($item['onlyOn'] === null || in_array($hotel, $item['onlyOn'], true)) && ! in_array($hotel, $item['notOn'], true));
    }

    /** @param Item $item */
    private function tradeable(array $item): bool
    {
        return $item['line'] !== 'hc';
    }

    /**
     * @param Item $item
     *
     * @return array{0: string, 1: string} the localized name, and the hotel whose localization it is
     */
    private function name(array $item, ?string $hotel): array
    {
        if ($hotel !== null && isset($item['names'][$hotel])) {
            return [$item['names'][$hotel], $hotel];
        }

        return [$item['names']['com'] ?? $item['cn'], 'com'];
    }

    /**
     * @param Item $item
     *
     * @return array<string, mixed>
     */
    private function summary(array $item, ?string $hotel): array
    {
        [$name, $nameHotel] = $this->name($item, $hotel);

        return [
            'classname' => $item['cn'],
            'name' => $name,
            'name_hotel' => $nameHotel,
            'type' => $item['type'],
            'category' => $item['category'],
            'line' => $item['line'],
            'capabilities' => ['tradeable' => $this->tradeable($item), 'rare' => $item['rare'], 'ltd' => $item['ltd'], 'nft' => false, 'is_clothing' => false],
            'release_year' => $item['year'],
        ];
    }

    /** @return array{kind: string, id: string, name: ?string} */
    private function ref(string $cn, ?string $hotel): array
    {
        $item = $this->data->items[$cn] ?? null;

        return ['kind' => 'furni', 'id' => $cn, 'name' => $item === null ? null : $this->name($item, $hotel)[0]];
    }

    private function isTable(string $cn): bool
    {
        return in_array($cn, $this->data->unreadTables, true) || in_array($cn, array_column($this->data->recipes, 'table'), true);
    }

    /**
     * @param callable(Recipe): bool $keep
     *
     * @return list<Recipe>
     */
    private function recipesWhere(callable $keep): array
    {
        return array_values(array_filter($this->data->recipes, $keep));
    }

    /**
     * @param Recipe $recipe
     *
     * @return array<string, mixed>
     */
    private function recipeSummary(array $recipe, ?string $hotel): array
    {
        $ingredients = [];
        $cost = 0;
        $complete = true;
        foreach ($recipe['ingredients'] as [$cn, $quantity]) {
            $price = $hotel === null ? null : ($this->data->prices[$hotel][$cn] ?? null);
            $ingredients[] = ['furni' => $this->ref($cn, $hotel), 'quantity' => $quantity, 'price' => $price];
            $complete = $complete && $price !== null;
            $cost += ($price ?? 0) * $quantity;
        }
        $row = [
            'output' => $this->ref($recipe['output'], $hotel),
            'output_quantity' => $recipe['qty'],
            'table' => $this->ref($recipe['table'], $hotel),
            'ingredient_count' => count($ingredients),
            'ingredients' => $ingredients,
        ];
        if ($hotel !== null) {
            $anyPriced = array_filter(array_column($ingredients, 'price'), static fn(mixed $p): bool => $p !== null) !== [];
            $row['valuation'] = ['hotel' => $hotel, 'ingredient_cost' => $anyPriced ? $cost : null, 'output_price' => $this->data->prices[$hotel][$recipe['output']] ?? null, 'complete' => $complete];
        }

        return $row;
    }

    /**
     * Recipes as an item's crafting context lists them (the recipe shape without `ingredient_count`).
     *
     * @param list<Recipe> $recipes
     *
     * @return list<array<string, mixed>>
     */
    private function contextRecipes(array $recipes, ?string $hotel): array
    {
        return array_map(fn(array $r): array => array_diff_key($this->recipeSummary($r, $hotel), ['ingredient_count' => true]), $recipes);
    }

    /** @return list<Bundle> */
    private function bundlesContaining(string $cn): array
    {
        return array_values(array_filter($this->data->bundles, static fn(array $b): bool => in_array($cn, array_column($b['items'], 0), true)));
    }

    /** @param Bundle $bundle */
    private function bundleName(array $bundle, ?string $hotel): string
    {
        return $bundle['names'][$hotel ?? 'com'] ?? $bundle['names']['com'] ?? $bundle['code'];
    }

    /**
     * @param Bundle $bundle
     *
     * @return array{credits: int, diamonds: int}|null
     */
    private function bundlePrice(array $bundle): ?array
    {
        return $bundle['price'] === null ? null : ['credits' => $bundle['price'][0] ?? 0, 'diamonds' => $bundle['price'][1] ?? 0];
    }

    /**
     * @param Bundle $bundle
     *
     * @return array<string, mixed>
     */
    private function bundleSummary(array $bundle, ?string $hotel): array
    {
        return [
            'code' => $bundle['code'],
            'name' => $this->bundleName($bundle, $hotel),
            'furni_count' => count($bundle['items']),
            'price' => $this->bundlePrice($bundle),
            'exclusive_count' => count(array_filter($bundle['items'], static fn(array $e): bool => $e[2])),
            'first_release_seen_at' => $bundle['first'],
            'latest_release_seen_at' => $bundle['latest'],
            'in_shop' => $bundle['inShop'],
        ];
    }

    /**
     * One page of rows, with a cursor that only this query accepts (as the real API does).
     *
     * @template T
     *
     * @param list<T>               $rows
     * @param array<string, string> $q
     *
     * @return array{rows: list<T>, meta: array<string, mixed>}|Response
     */
    private function slice(array $rows, array $q, int $default, int $max, bool $withTotal): array|Response
    {
        $limit = isset($q['limit']) ? (int) $q['limit'] : $default;
        if ($limit < 1 || $limit > $max) {
            return MockResponse::problem(400, 'invalid-parameter', "limit must be 1–$max.");
        }
        $signature = substr(md5(serialize(array_diff_key($q, ['cursor' => true, 'limit' => true]))), 0, 8);
        $offset = 0;
        if (isset($q['cursor'])) {
            $decoded = (string) base64_decode(strtr($q['cursor'], '-_', '+/'), true);
            if (! preg_match('~^'.$signature.':(\d+)$~', $decoded, $m)) {
                return MockResponse::problem(400, 'invalid-cursor', 'This cursor belongs to a different query.');
            }
            $offset = (int) $m[1];
        }
        $slice = array_slice($rows, $offset, $limit);
        $next = $offset + $limit < count($rows) ? rtrim(strtr(base64_encode($signature.':'.($offset + $limit)), '+/', '-_'), '=') : null;
        $meta = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $next];
        if ($withTotal) {
            $meta['total'] = count($rows);
        }

        return ['rows' => $slice, 'meta' => $meta];
    }

    /** @return array<string, mixed> */
    private function coverage(string $dataset, string $note): array
    {
        return ['dataset' => $dataset, 'hotels' => ['nl'], 'since' => '2026-05-01', 'cadence_class' => 'batch', 'note' => $note];
    }

    /** @return array<string, mixed> */
    private function bundleCoverage(): array
    {
        return $this->coverage('bundles', "Bundle contents are observed in the NL catalogue and are the same on every hotel; prices and shop presence are NL's.");
    }

    /** @return array<string, mixed> */
    private function recipeCoverage(): array
    {
        return $this->coverage('recipes', 'Recipes are the same on every hotel but are observed on NL.');
    }

    /**
     * @param array<string, mixed>|null $page
     * @param array<string, mixed>      $availability
     * @param array<string, mixed>|null $coverage
     */
    private function ok(mixed $data, ?string $hotel, ?array $page = null, array $availability = ['state' => 'available'], ?array $coverage = null): Response
    {
        $overrides = ['generated_at' => $this->data->asOf, 'availability' => $availability];
        $overrides['freshness'] = ['as_of' => $this->data->asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 14400, 'next_expected_at' => null, 'age_s' => 0];
        if ($hotel !== null) {
            $overrides['hotel'] = $hotel;
        }
        if ($coverage !== null) {
            $overrides['coverage'] = $coverage;
        }
        if ($page !== null) {
            $overrides['page'] = $page;
        }

        return MockResponse::envelope($data, MockResponse::meta($overrides), [
            'Cache-Control' => self::CACHE,
            'X-RateLimit-Cost' => '0',
            'ETag' => 'W/"fixture-'.substr(md5((string) json_encode($data)), 0, 12).'"',
        ]);
    }
}
