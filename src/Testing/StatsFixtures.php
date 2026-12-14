<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid clothing-statistics and leaderboard answers for tests: real responses for
 * {@see MockTransport}, so a site's wear and leaderboard pages run through the SDK's real query
 * path without the network. The SDK's contract suite validates every one of them.
 *
 * ```php
 * $nl = Furni::client('test-key', transport: StatsFixtures::transport())->hotel(Hotel::NL);
 * $nl->clothing()->item(StatsFixtures::HAIR)->popularity()->get();
 * $nl->clothing()->popular()->filter(part: 'hr', metric: PopularityMetric::Owners)->page();
 * $nl->leaderboards()->get(Board::TopRatedRooms)->page();
 * ```
 *
 * Coverage (the case list the reference fansite renders):
 * - popularity: {@see HAIR} with a trend, {@see FLUFFY} without, owners ≠ wearers, `one_in`,
 *   `rank` of `of`, the method and the tracked population; {@see UNWORN} `never-observed-worn`
 *   (no block); an unknown classname 404;
 * - colours: worn colourways with share and rank (`limit` honoured), {@see PLAIN} `not-colorable`,
 *   {@see UNWORN} `never-observed-worn`;
 * - wearers: a 20-player sample with its population, `random` in another order than the default,
 *   {@see UNWORN} `never-observed-worn`;
 * - popular: parts `hr` and `ch`, `metric` owners and wearers in different orders, every label,
 *   {@see PER_PAGE} rows per page with a `next_cursor`;
 * - leaderboards: all six boards with their populations; user, room, group and clothing subjects
 *   (`kind: clothing`), per-entry `as_of`, `value_label`; `most-worn-clothing` narrowed by
 *   `part`; `rarest-badges` empty (`board-empty`); an unknown board 404; a second page on
 *   `badge-collectors`;
 * - movers (S8a): the three windows (24h without a sales figure), up and down, `direction`,
 *   `min_sold` and `min_price` narrowing with the server's defaults, `no-movers-match`, FI's 30-day
 *   window `window-not-collected`, a second page, each row's `freshness`.
 *
 * Every hotel is answered (these datasets are served on all nine), with that hotel's code in the
 * answers. Classnames are the contract's examples ({@see HAIR}, {@see FLUFFY}) or plainly
 * invented (`clothing_fixture_…`); players, rooms and groups are invented.
 */
final class StatsFixtures
{
    /** Worn, colourable, with a trend (the contract's example). */
    public const HAIR = 'clothing_harajukuhair';

    /** The most worn, with no trend yet (the contract's example). */
    public const FLUFFY = 'clothing_nt_shortfluffy';

    /** Worn, but one colour only: `not-colorable`. */
    public const PLAIN = 'clothing_fixture_plainshirt';

    /** Never seen worn: `never-observed-worn` on popularity, colours and wearers. */
    public const UNWORN = 'clothing_fixture_neverworn';

    /** Rows per fixture page of the popular list and the badge-collectors board. */
    public const PER_PAGE = 3;

    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const METHOD = ['name' => 'clothing-popularity', 'version' => '2026.11', 'url' => 'https://furni.info/docs/methods/clothing-popularity'];

    private const PLAYERS = ['Example-Copperwind', 'Example-Tallowby', 'Example-Mosswick', 'Example-Quillbeck', 'Example-Lanternmoss', 'Example-Emberlane', 'Example-Driftwool', 'Example-Pebblecrest', 'Example-Thistlebrook', 'Example-Marrowfen',
        'Example-Saltmarrow', 'Example-Fennwhistle', 'Example-Glimmerdale', 'Example-Ashgrove', 'Example-Rookwhistle', 'Example-Brambleshaw', 'Example-Cinderloft', 'Example-Willowmere', 'Example-Larkspurr', 'Example-Gorsefield'];

    /** classname => [name, part, owners, wearers, label, release year] */
    private const ITEMS = [
        self::HAIR => ['Harajuku Haar', 'hr', 22524, 7557, 'wildly_popular', 2011],
        self::FLUFFY => ['Slordige Haarkuif', 'hr', 75572, 22530, 'wildly_popular', 2020],
        self::PLAIN => ['Effen Shirt', 'ch', 9000, 1200, 'popular', 2014],
        'clothing_fixture_vest' => ['Gebreid Vest', 'ch', 3100, 2900, 'common', 2018],
        'clothing_fixture_braids' => ['Lange Vlechten', 'hr', 400, 350, 'niche', 2022],
        'clothing_fixture_cape' => ['Fluwelen Cape', 'ch', 12, 3, 'very_niche', 2025],
    ];

    // --- one item ------------------------------------------------------------------------------

    /** An item's popularity on `$hotel`; {@see UNWORN} has no block: `data: {}` under `known_empty`, `never-observed-worn`. */
    public static function popularity(string $classname = self::HAIR, string $hotel = 'nl'): Response
    {
        if ($classname === self::UNWORN) {
            return self::answer(new \stdClass(), self::meta($hotel, ['default' => 'derived', 'fields' => ['owner_count' => 'observed', 'wearer_count' => 'observed']], self::neverWorn(), method: true)); // `{}`, never null
        }
        if (! isset(self::ITEMS[$classname])) {
            return self::unknown($classname);
        }

        return self::answer(self::block($classname, $hotel), self::meta($hotel, ['default' => 'derived', 'fields' => ['owner_count' => 'observed', 'wearer_count' => 'observed']], method: true));
    }

    /** The worn colourways, most worn first (`limit` honoured); {@see PLAIN} `not-colorable`, {@see UNWORN} `never-observed-worn`. */
    public static function colors(string $classname = self::HAIR, string $hotel = 'nl', int $limit = 20): Response
    {
        $provenance = ['default' => 'observed', 'fields' => ['colorways.share' => 'derived', 'colorways.rank' => 'derived']];
        if ($classname === self::UNWORN || $classname === self::PLAIN) {
            $availability = $classname === self::PLAIN ? ['state' => 'known_empty', 'reason' => 'not-colorable'] : self::neverWorn();

            return self::answer(new \stdClass(), self::meta($hotel, $provenance, $availability, method: true) + ['page' => ['count' => 0, 'limit' => $limit, 'next_cursor' => null, 'total' => 0]]); // `{}`, never null
        }
        if (! isset(self::ITEMS[$classname])) {
            return self::unknown($classname);
        }
        [$name, $part, , $wearers] = self::ITEMS[$classname];
        $shares = $classname === self::HAIR ? [[45, 'F6D059', 0.41], [61, '2D2D2D', 0.26], [1408, 'C74400', 0.19], [42, 'FFFFFF', 0.14]] : [[31, 'D6A47B', 0.7], [45, 'F6D059', 0.3]];
        $colorways = [];
        foreach (array_slice($shares, 0, $limit) as $i => [$id, $hex, $share]) {
            $colorways[] = ['part' => $part, 'color_ids' => [$id], 'colors' => [$hex], 'wearer_count' => (int) round($wearers * $share), 'share' => $share, 'rank' => $i + 1];
        }

        // The colours come as one list; `meta.page` says so (count of colorways, no further page).
        $page = ['count' => count($colorways), 'limit' => $limit, 'next_cursor' => null, 'total' => count($colorways)];

        return self::answer(['furni' => ['kind' => 'clothing', 'id' => $classname, 'name' => $name], 'wearer_count' => $wearers, 'colorways' => $colorways], self::meta($hotel, $provenance, method: true) + ['page' => $page]);
    }

    /**
     * A sample of public wearers (`-observed_at` by default; `random` is a fixed shuffle);
     * {@see UNWORN} `never-observed-worn`.
     *
     * @param array<string, string> $query
     */
    public static function wearers(string $classname = self::HAIR, array $query = ['hotel' => 'nl']): Response
    {
        $hotel = $query['hotel'] ?? 'nl';
        if (! isset(self::ITEMS[$classname]) && $classname !== self::UNWORN) {
            return self::unknown($classname);
        }
        $rows = [];
        $count = match ($classname) {
            self::HAIR => 20,
            self::UNWORN => 0,
            default => 4,
        };
        foreach (array_slice(self::PLAYERS, 0, $count) as $i => $name) {
            $rows[] = ['user' => self::user($hotel, $i, $name), 'colors' => [$i % 2 === 0 ? 'F6D059' : '2D2D2D'], 'observed_at' => sprintf('2026-09-17T%02d:%02d:00Z', 9 - intdiv($i, 6), 50 - ($i % 6) * 8)];
        }
        if (($query['sort'] ?? '-observed_at') === 'random') {
            $rows = array_merge(...array_map(null, array_slice($rows, intdiv(count($rows), 2)), array_slice($rows, 0, intdiv(count($rows), 2))));
            $rows = array_values(array_filter($rows));
        }
        $limit = (int) ($query['limit'] ?? 20);
        $slice = array_slice($rows, 0, $limit);
        $meta = self::meta($hotel, ['default' => 'fact', 'fields' => ['observed_at' => 'observed']], $slice === [] ? self::neverWorn() : null, kind: 'observed');
        $of = ['clothing_harajukuhair' => 6902, self::UNWORN => 0][$classname] ?? 40;
        $meta['population'] = ['scope' => 'sampled', 'size' => count($slice), 'as_of' => '2026-09-17T09:45:00Z', 'note' => 'A bounded sample of public profiles; the underlying scope is tracked_users.'] + ($of > 0 ? ['of' => $of, 'share' => round(count($slice) / $of, 4)] : []);
        $meta['page'] = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => null];

        return self::answer($slice, $meta);
    }

    // --- the popular list ----------------------------------------------------------------------

    /**
     * The hotel's items by `metric` (wearers by default), highest first, then classname; `part`
     * narrows; {@see PER_PAGE} rows per page behind `next_cursor`.
     *
     * @param array<string, string> $query
     */
    public static function popular(array $query = ['hotel' => 'nl']): Response
    {
        $hotel = $query['hotel'] ?? 'nl';
        $metric = ($query['metric'] ?? 'wearers') === 'owners' ? 2 : 3;
        $items = array_filter(self::ITEMS, static fn(array $i): bool => ! isset($query['part']) || $i[1] === $query['part']);
        uksort($items, static fn(string $a, string $b): int => [self::ITEMS[$b][$metric], $a] <=> [self::ITEMS[$a][$metric], $b]);
        $rows = [];
        foreach (array_keys($items) as $i => $classname) {
            [$name, , , , , $year] = self::ITEMS[$classname];
            $rows[] = ['rank' => $i + 1, 'furni' => ['classname' => $classname, 'name' => $name, 'name_hotel' => $hotel, 'type' => 'clothing', 'category' => 'clothing', 'line' => null,
                'capabilities' => ['tradeable' => false, 'rare' => false, 'ltd' => false, 'nft' => false, 'is_clothing' => true], 'release_year' => $year], 'popularity' => self::block($classname, $hotel)];
        }

        return self::paged($rows, $query, 25, $hotel, ['default' => 'derived', 'fields' => ['furni' => 'fact']], self::WARM, null, 2, method: self::METHOD);
    }

    // --- leaderboards --------------------------------------------------------------------------

    /**
     * One board on `$hotel`; `part` narrows `most-worn-clothing`; `rarest-badges` is `board-empty`;
     * an unknown board is a 404. `badge-collectors` has a second page.
     *
     * @param array<string, string> $query
     */
    public static function leaderboard(string $board = 'badge-collectors', string $hotel = 'nl', array $query = []): Response
    {
        $at = static fn(int $i): string => sprintf('2026-09-%02dT%02d:00:00Z', 10 + $i, 4 + $i);
        $entry = static fn(int $rank, array $subject, int|float $value, string $label, int $i): array => ['rank' => $rank, 'subject' => $subject, 'value' => $value, 'value_label' => $label, 'as_of' => $at($i)];
        $population = static fn(string $scope, int $size, ?int $of, string $note): array => ['scope' => $scope, 'size' => $size, 'as_of' => '2026-09-17T10:00:00Z', 'note' => $note] + ($of === null ? [] : ['of' => $of, 'share' => round($size / $of, 3)]);

        [$entries, $scope] = match ($board) {
            'badge-collectors' => [self::userEntries($hotel, [497, 481, 466, 440, 402], 'badges', $entry), $population('enriched_users', 84210, 1981000, 'Ranks the players whose full badge set has been collected, not every player on the hotel.')],
            'levels' => [self::userEntries($hotel, [62, 60, 59], 'level', $entry), $population('enriched_users', 84210, 1981000, 'Ranks the players whose full profile has been collected, not every player on the hotel.')],
            'top-rated-rooms' => [[
                $entry(1, ['kind' => 'room', 'id' => "r-hh{$hotel}-88aa3d21", 'hotel' => $hotel, 'name' => 'Example Showroom'], 4120, 'rating', 0),
                $entry(2, ['kind' => 'room', 'id' => "r-hh{$hotel}-3b4c5d6e", 'hotel' => $hotel, 'name' => 'Museum Annex'], 3988, 'rating', 1),
            ], $population('discovered_rooms', 2600000, null, 'Ranks the rooms Furni.info has discovered, a fraction of the hotel.')],
            'largest-groups' => [[
                $entry(1, ['kind' => 'group', 'id' => "g-hh{$hotel}-4f26b1c0", 'hotel' => $hotel, 'name' => 'Example Guild'], 1834, 'members', 0),
                $entry(2, ['kind' => 'group', 'id' => "g-hh{$hotel}-5a6b7c8d", 'hotel' => $hotel, 'name' => 'Guild of Lanterns'], 990, 'members', 2),
            ], $population('discovered_groups', 412000, null, 'Ranks the groups Furni.info has discovered, by their last complete member count.')],
            'most-worn-clothing' => [self::wornEntries($query['part'] ?? null, $entry), $population('tracked_users', 2031400, null, 'Counts are over the players we track on this hotel.')],
            'rarest-badges' => [[], $population('hotel', 12840, 13842, 'Ranks the hotel\'s badges that have an official owner count, fewest owners first.')],
            default => [null, null],
        };
        if ($entries === null || $scope === null) {
            return MockResponse::problem(404, 'not-found', "No leaderboard {$board}.");
        }

        return self::paged(
            $entries,
            $query,
            50,
            $hotel,
            ['default' => 'derived', 'fields' => ['entries.subject' => 'fact', 'entries.value' => 'observed']],
            self::BATCH,
            $entries === [] ? ['state' => 'known_empty', 'reason' => 'board-empty'] : null,
            2,
            ['board' => $board, 'hotel' => $hotel],
            ['name' => "leaderboard:{$board}", 'version' => '2026.11', 'url' => 'https://furni.info/docs/methods/leaderboards'],
            $scope,
        );
    }

    // --- movers (S8a) ---------------------------------------------------------------------------

    /**
     * The movers board on `$hotel` (`/insights/movers`), by the size of the move, filtered as the
     * server does, its defaults included (`window` 24h; `min_sold` 3, never applied to 24h, which has
     * no sales fact; `min_price` 10 on `price_from`); {@see PER_PAGE} rows per page. FI has no 30-day
     * window yet (`window-not-collected`, `data: null`); a filter that leaves nothing is
     * `known_empty` (`no-movers-match`).
     *
     * @param array<string, string> $query
     */
    public static function movers(string $hotel = 'nl', array $query = []): Response
    {
        $window = $query['window'] ?? '24h';
        $provenance = ['default' => 'derived', 'fields' => ['furni' => 'fact', 'price_from' => 'fact', 'price_to' => 'fact', 'from_day' => 'fact', 'to_day' => 'fact', 'sold_count_window' => 'fact', 'freshness' => 'observed']];
        $method = ['name' => 'movers', 'version' => '2026.11', 'url' => 'https://furni.info/docs/methods/movers'];
        $note = $window === '24h'
            ? '24h window: no 24-hour sales fact exists, so min_sold is not applied and sold_count_window is null; min_price applies.'
            : 'Items with at least min_sold sales in the window and a starting price of at least min_price.';
        $population = ['scope' => 'priced_items', 'size' => 4120, 'as_of' => '2026-09-17T10:10:30Z', 'note' => $note];
        if ($hotel === 'fi' && $window === '30d') {
            $meta = self::meta($hotel, $provenance, ['state' => 'not_collected', 'reason' => 'window-not-collected', 'detail' => 'The 30-day window needs closed-day sales, which are not held for this hotel yet.'], cadence: 300);
            $meta['population'] = $population;
            $meta['method'] = $method;

            return self::answer(null, $meta, 2);
        }
        $minSold = (int) ($query['min_sold'] ?? 3);
        $minPrice = (int) ($query['min_price'] ?? 10);
        $rows = array_values(array_filter(self::moverRows($hotel, $window), static fn(array $m): bool => (! isset($query['direction']) || $m['direction'] === $query['direction'])
            && ($m['sold_count_window'] === null || $m['sold_count_window'] >= $minSold)
            && $m['price_from'] >= $minPrice));
        usort($rows, static fn(array $a, array $b): int => [abs($b['change']), $a['furni']['id']] <=> [abs($a['change']), $b['furni']['id']]);

        return self::paged($rows, $query, 50, $hotel, $provenance, self::WARM, ['state' => 'known_empty', 'reason' => 'no-movers-match'], 2, method: $method, population: $population);
    }

    // --- transports ----------------------------------------------------------------------------

    /**
     * A transport answering the clothing statistics (`/clothing/{cn}/popularity|colors|wearers`,
     * `/clothing/popular`) and `/hotels/{hotel}/insights/leaderboards/{board}` on every hotel, as
     * described in the class description. Any other route, item or board is a 404.
     */
    public static function transport(): MockTransport
    {
        return new MockTransport(static function (Request $request): Response {
            $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);
            $hotel = $query['hotel'] ?? 'nl';

            return match (true) {
                $path === '/clothing/popular' => self::popular($query),
                preg_match('#^/clothing/([A-Za-z0-9_.*-]+)/popularity$#', $path, $m) === 1 => self::popularity($m[1], $hotel),
                preg_match('#^/clothing/([A-Za-z0-9_.*-]+)/colors$#', $path, $m) === 1 => self::colors($m[1], $hotel, (int) ($query['limit'] ?? 20)),
                preg_match('#^/clothing/([A-Za-z0-9_.*-]+)/wearers$#', $path, $m) === 1 => self::wearers($m[1], $query),
                preg_match('#^/hotels/([a-z]+)/insights/leaderboards/([a-z-]+)$#', $path, $m) === 1 => self::leaderboard($m[2], $m[1], $query),
                preg_match('#^/hotels/([a-z]+)/insights/movers$#', $path, $m) === 1 => self::movers($m[1], $query),
                default => MockResponse::problem(404, 'not-found', "StatsFixtures has no answer for {$path}."),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers. All are contract-valid; the SDK's
     * contract suite validates them.
     *
     * @return array<string, array{operation: string, response: Response}>
     */
    public static function all(): array
    {
        $out = [
            'popularity' => ['operation' => 'clothing.popularity', 'response' => self::popularity()],
            'popularityNoTrend' => ['operation' => 'clothing.popularity', 'response' => self::popularity(self::FLUFFY)],
            'popularityNeverWorn' => ['operation' => 'clothing.popularity', 'response' => self::popularity(self::UNWORN)],
            'popularityUnknown' => ['operation' => 'clothing.popularity', 'response' => self::popularity('clothing_fixture_nosuch')],
            'colors' => ['operation' => 'clothing.colors', 'response' => self::colors()],
            'colorsLimited' => ['operation' => 'clothing.colors', 'response' => self::colors(self::HAIR, 'nl', 2)],
            'colorsNotColorable' => ['operation' => 'clothing.colors', 'response' => self::colors(self::PLAIN)],
            'colorsNeverWorn' => ['operation' => 'clothing.colors', 'response' => self::colors(self::UNWORN)],
            'wearers' => ['operation' => 'clothing.wearers', 'response' => self::wearers()],
            'wearersRandom' => ['operation' => 'clothing.wearers', 'response' => self::wearers(self::HAIR, ['hotel' => 'nl', 'sort' => 'random'])],
            'wearersNeverWorn' => ['operation' => 'clothing.wearers', 'response' => self::wearers(self::UNWORN)],
            'popular' => ['operation' => 'clothing.popular', 'response' => self::popular()],
            'popularByOwners' => ['operation' => 'clothing.popular', 'response' => self::popular(['hotel' => 'nl', 'metric' => 'owners'])],
            'popularHair' => ['operation' => 'clothing.popular', 'response' => self::popular(['hotel' => 'nl', 'part' => 'hr'])],
            'popularPage2' => ['operation' => 'clothing.popular', 'response' => self::popular(['hotel' => 'nl', 'cursor' => 'o'.self::PER_PAGE])],
            'leaderboardUnknown' => ['operation' => 'insights.leaderboards', 'response' => self::leaderboard('fixture-nosuch')],
            'mostWornHair' => ['operation' => 'insights.leaderboards', 'response' => self::leaderboard('most-worn-clothing', 'nl', ['part' => 'hr'])],
            'badgeCollectorsPage2' => ['operation' => 'insights.leaderboards', 'response' => self::leaderboard('badge-collectors', 'nl', ['cursor' => 'o'.self::PER_PAGE])],
        ];
        foreach (['24h', '7d', '30d'] as $window) {
            $out["movers({$window})"] = ['operation' => 'insights.movers', 'response' => self::movers('nl', ['window' => $window])];
        }
        $out['moversPage2'] = ['operation' => 'insights.movers', 'response' => self::movers('nl', ['cursor' => 'o'.self::PER_PAGE])];
        $out['moversDown'] = ['operation' => 'insights.movers', 'response' => self::movers('nl', ['direction' => 'down'])];
        $out['moversNoMatch'] = ['operation' => 'insights.movers', 'response' => self::movers('nl', ['window' => '7d', 'min_sold' => '100'])];
        $out['moversWindowNotCollected'] = ['operation' => 'insights.movers', 'response' => self::movers('fi', ['window' => '30d'])];
        foreach (['badge-collectors', 'rarest-badges', 'top-rated-rooms', 'largest-groups', 'most-worn-clothing', 'levels'] as $board) {
            $out["leaderboard({$board})"] = ['operation' => 'insights.leaderboards', 'response' => self::leaderboard($board)];
        }

        return $out;
    }

    // --- building blocks -----------------------------------------------------------------------

    /**
     * The movers of one window on `$hotel`, unsorted and unfiltered.
     *
     * @return list<array{furni: array{kind: string, id: string, name: string}, hotel: string, window: string, price_from: int, price_to: int, from_day: string|null, to_day: string|null, change: float, direction: string, sold_count_window: int|null, freshness: array<string, mixed>}>
     */
    private static function moverRows(string $hotel, string $window): array
    {
        $rows = [
            '24h' => [['hween26_pumpkinthrone', 'Pompoentroon', 120, 185, null], ['sofa_silo', 'Silo Bank', 135, 81, null], ['rare_parasol', 'Parasol', 690, 862, null], ['throne', 'Troon', 400, 300, null], ['chair_norja', 'Norja Stoel', 90, 99, null]],
            '7d' => [['hween26_pumpkinthrone', 'Pompoentroon', 100, 185, 14], ['rare_parasol', 'Parasol', 900, 690, 6], ['throne', 'Troon', 300, 380, 2]],
            '30d' => [['hc_chr', 'HC Stoel', 6000, 5000, 4], ['hween26_pumpkinthrone', 'Pompoentroon', 80, 185, 40]],
        ][$window] ?? [];
        $out = [];
        foreach ($rows as $i => [$classname, $name, $from, $to, $sold]) {
            $out[] = ['furni' => ['kind' => 'furni', 'id' => $classname, 'name' => $name], 'hotel' => $hotel, 'window' => $window, 'price_from' => $from, 'price_to' => $to,
                'from_day' => $window === '24h' ? null : ($window === '7d' ? '2026-09-10' : '2026-08-18'), 'to_day' => $window === '24h' ? null : '2026-09-16',
                'change' => round(($to - $from) / $from, 4), 'direction' => $to >= $from ? 'up' : 'down', 'sold_count_window' => $sold,
                'freshness' => ['as_of' => sprintf('2026-09-17T10:%02d:02Z', 10 - $i), 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => 60, 'next_expected_at' => sprintf('2026-09-17T10:%02d:02Z', 11 - $i), 'age_s' => 101 + 60 * $i]];
        }

        return $out;
    }

    /** @return array<string, mixed> one item's popularity block on `$hotel` */
    private static function block(string $classname, string $hotel): array
    {
        [, $part, $owners, $wearers, $label] = self::ITEMS[$classname];
        $samePart = array_filter(self::ITEMS, static fn(array $i): bool => $i[1] === $part);
        uasort($samePart, static fn(array $a, array $b): int => $b[3] <=> $a[3]);

        return ['hotel' => $hotel, 'owner_count' => $owners, 'wearer_count' => $wearers, 'owner_share' => round($owners / 2031400, 4), 'one_in' => (int) round(2031400 / $owners),
            'rank' => (int) array_search($classname, array_keys($samePart), true) + 1, 'of' => $part === 'hr' ? 743 : 512, 'label' => $label,
            'trend' => $classname === self::HAIR ? ['window_days' => 30, 'owner_delta' => 412, 'wearer_delta' => -38] : null, 'computed_at' => '2026-09-17T09:45:00Z'];
    }

    /**
     * The most-worn board's entries, optionally for one part type.
     *
     * @param \Closure(int, array<string, mixed>, int|float, string, int): array<string, mixed> $entry
     *
     * @return list<array<string, mixed>>
     */
    private static function wornEntries(?string $part, \Closure $entry): array
    {
        $items = array_filter(self::ITEMS, static fn(array $i): bool => $part === null || $i[1] === $part);
        uasort($items, static fn(array $a, array $b): int => $b[3] <=> $a[3]);
        $out = [];
        foreach (array_keys($items) as $i => $classname) {
            $out[] = $entry($i + 1, ['kind' => 'clothing', 'id' => $classname, 'name' => self::ITEMS[$classname][0]], self::ITEMS[$classname][3], 'wearers', $i);
        }

        return $out;
    }

    /**
     * User entries ranked by `$values`, one invented public player each.
     *
     * @param list<int>                                                                       $values
     * @param \Closure(int, array<string, mixed>, int|float, string, int): array<string, mixed> $entry
     *
     * @return list<array<string, mixed>>
     */
    private static function userEntries(string $hotel, array $values, string $label, \Closure $entry): array
    {
        $out = [];
        foreach ($values as $i => $value) {
            $out[] = $entry($i + 1, self::user($hotel, $i, self::PLAYERS[$i]), $value, $label, $i);
        }

        return $out;
    }

    /** @return array<string, mixed> an invented public player on `$hotel` */
    private static function user(string $hotel, int $i, string $name): array
    {
        return ['kind' => 'user', 'id' => sprintf('hh%s-fx%06d', $hotel, $i + 1), 'hotel' => $hotel, 'name' => $name, 'figure' => 'hr-3871-45.hd-3091-1370', 'motto' => '', 'gender' => $i % 2 === 0 ? 'M' : 'F', 'online' => $i % 3 === 0];
    }

    /** @return array<string, string> */
    private static function neverWorn(): array
    {
        return ['state' => 'known_empty', 'reason' => 'never-observed-worn'];
    }

    private static function unknown(string $classname): Response
    {
        return MockResponse::problem(404, 'not-found', "No clothing item {$classname}.");
    }

    /**
     * @param list<array<string, mixed>>  $rows
     * @param array<string, string>       $query
     * @param array<string, mixed>        $provenance
     * @param array<string, string>|null  $empty      the availability when nothing is left
     * @param array<string, string>|null  $object     the paged object's other fields (rows then go in `entries`)
     * @param array<string, string>       $method
     * @param array<string, mixed>|null   $population
     */
    private static function paged(array $rows, array $query, int $default, string $hotel, array $provenance, string $cacheControl, ?array $empty, int $cost, ?array $object = null, array $method = self::METHOD, ?array $population = null): Response
    {
        $limit = (int) ($query['limit'] ?? $default);
        $offset = (int) ltrim($query['cursor'] ?? 'o0', 'o');
        $size = min($limit, self::PER_PAGE);
        $slice = array_slice($rows, $offset, $size);
        $meta = self::meta($hotel, $provenance, $rows === [] ? $empty : null, cadence: $object === null ? 900 : 3600, kind: 'computed', class: $object === null ? 'warm' : 'batch');
        $meta['population'] = $population ?? ['scope' => 'tracked_users', 'size' => 2031400, 'as_of' => '2026-09-17T09:45:00Z'];
        $meta['method'] = $method;
        $meta['page'] = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $offset + $size < count($rows) ? 'o'.($offset + $size) : null];

        return self::answer($object === null ? $slice : $object + ['entries' => $slice], $meta, $cost, $cacheControl);
    }

    /**
     * @param array<string, mixed>       $provenance
     * @param array<string, string>|null $availability null: available
     *
     * @return array<string, mixed>
     */
    private static function meta(string $hotel, array $provenance, ?array $availability = null, bool $method = false, int $cadence = 900, string $kind = 'computed', string $class = 'warm'): array
    {
        $meta = ['generated_at' => '2026-09-17T10:00:00Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T09:45:00Z', 'as_of_kind' => $kind, 'cadence_class' => $class, 'cadence_s' => $cadence, 'next_expected_at' => '2026-09-17T10:00:00Z', 'age_s' => 300],
            'provenance' => $provenance, 'availability' => $availability ?? ['state' => 'available'],
            'population' => ['scope' => 'tracked_users', 'size' => 2031400, 'as_of' => '2026-09-17T09:45:00Z', 'note' => 'Counts are over the players we track on this hotel, not the hotel\'s population.']];
        if ($method) {
            $meta['method'] = self::METHOD;
        }

        return $meta;
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta, int $cost = 1, string $cacheControl = self::WARM): Response
    {
        $body = ['data' => $data, 'meta' => $meta];

        return MockResponse::json(200, $body, ['X-RateLimit-Cost' => (string) $cost, 'Cache-Control' => $cacheControl, 'ETag' => 'W/"c-'.md5((string) json_encode($body)).'"']);
    }
}
