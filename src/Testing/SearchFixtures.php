<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid answers for the hotel-wide search, the badge search and similar items, for tests: real
 * responses for {@see MockTransport}, so a search box, a badge finder or a "you may also like" strip run
 * through the SDK's real query path without the network. The SDK's contract suite validates every one.
 *
 * ```php
 * $nl = Furni::client('test-key', transport: SearchFixtures::transport())->hotel(Hotel::NL);
 * $nl->search('ana')->types(SearchKind::Users, SearchKind::Badges)->take(2)->get();
 * $nl->badges()->search('login')->list();
 * $nl->furni()->item('throne')->similar()->take(1)->list();
 * ```
 *
 * The data is the same for any text of two characters or more, so a test chooses its case by the text:
 * - an ordinary text answers every requested kind with hits, `types` and `take()` honoured, `has_more`
 *   when a kind holds more than the limit;
 * - {@see NO_MATCH} answers every kind with no hits (`known_empty`, `no-match`);
 * - {@see ONE_KIND_TIMES_OUT} answers every kind but rooms, which is null (`section-timeout`): the
 *   call succeeds with `complete: false`, and `unavailable()` is `[SearchKind::Rooms]`;
 * - {@see ALL_KINDS_FAIL} is the 503 the API answers when every requested kind failed;
 * - a text shorter than two characters is the 400 `invalid-parameter` (`param: q`).
 *
 * Players, rooms and groups are invented; the furni and badge codes are the contract's examples.
 *
 * @since 1.0.0-beta.2
 */
final class SearchFixtures
{
    public const NO_MATCH = 'zzzzqq';

    public const ONE_KIND_TIMES_OUT = 'fixture-timeout';

    public const ALL_KINDS_FAIL = 'fixture-down';

    /** A furni with nothing similar to it: `known_empty`, `no-similar-items`. */
    public const LONELY = 'fixture_lonely';

    /** A classname no item has: a 404. */
    public const UNKNOWN = 'fixture_nosuch';

    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=14400';

    private const KINDS = ['users', 'groups', 'rooms', 'furni', 'badges'];

    /** @var array<string, string> */
    private const OWN_SEARCH = ['users' => 'hotels/{hotel}/users/search', 'groups' => 'hotels/{hotel}/groups/search', 'rooms' => 'hotels/{hotel}/rooms/search', 'furni' => 'furni/search', 'badges' => 'badges/search'];

    /** @return array<string, list<array<string, mixed>>> */
    private static function hits(): array
    {
        return [
            'users' => [
                [
                    'user' => [
                        'habbo_id' => 'hhnl-9f1c2a7e',
                        'hotel' => 'nl',
                        'name' => 'Example-Ana',
                        'figure' => 'hr-3871-35.hd-3091-1370',
                        'motto' => 'building things',
                        'gender' => 'M',
                        'online' => false,
                        'member_since' => '2004-08-14T12:01:33Z',
                        'profile_visible' => true,
                        'observations' => ['activity_class' => 'recent', 'first_seen_at' => '2026-08-07T09:12:00Z', 'last_seen_at' => '2026-09-17T09:58:21Z', 'last_seen_online_at' => '2026-09-16T21:40:10Z', 'last_changed_at' => null, 'visibility_checked_at' => '2026-09-17T09:58:21Z'],
                    ],
                    'matched_on' => 'name',
                    'matched_name' => 'Example-Ana',
                    'score' => 0.94,
                ],
                [
                    'user' => [
                        'habbo_id' => 'hhnl-77ab05e3',
                        'hotel' => 'nl',
                        'name' => 'Example-Anna',
                        'figure' => 'hr-3871-35.hd-3091-1370',
                        'motto' => 'building things',
                        'gender' => 'M',
                        'online' => false,
                        'member_since' => '2004-08-14T12:01:33Z',
                        'profile_visible' => true,
                        'observations' => ['activity_class' => 'recent', 'first_seen_at' => '2026-08-07T09:12:00Z', 'last_seen_at' => '2026-09-17T09:58:21Z', 'last_seen_online_at' => '2026-09-16T21:40:10Z', 'last_changed_at' => null, 'visibility_checked_at' => '2026-09-17T09:58:21Z'],
                    ],
                    'matched_on' => 'former_name',
                    'matched_name' => 'Example-Anah',
                    'score' => 0.71,
                ],
            ],
            'groups' => [
                [
                    'group' => [
                        'group_id' => 'g-hhnl-4f26b1c0',
                        'hotel' => 'nl',
                        'name' => 'Example Guild',
                        'description' => null,
                        'type' => 'closed',
                        'badge_code' => 'b0503Xs09114s05013s19114',
                        'colours' => ['#1a1a1a', '#c0392b'],
                        'room' => ['kind' => 'room', 'id' => 'r-hhnl-88aa3d21', 'hotel' => 'nl', 'name' => 'Example Workshop'],
                        'member_count' => 1834,
                        'observations' => ['first_seen_at' => '2026-08-07T11:00:00Z', 'member_count_as_of' => '2026-09-14T02:00:00Z'],
                    ],
                    'score' => 0.88,
                ],
            ],
            'rooms' => [
                [
                    'room' => [
                        'room_id' => 'r-hhnl-88aa3d21',
                        'numeric_id' => 12345678,
                        'hotel' => 'nl',
                        'name' => 'Example Showroom',
                        'description' => 'Museum.',
                        'owner' => ['kind' => 'user', 'id' => 'hhnl-9f1c2a7e', 'hotel' => 'nl', 'name' => 'Example-Ana'],
                        'group' => null,
                        'created_at' => '2019-03-02T17:44:10Z',
                        'rating' => 412,
                        'tags' => ['museum'],
                        'categories' => ['Kunst'],
                        'max_visitors' => 25,
                        'thumbnail_url' => null,
                        'observations' => ['first_seen_at' => null, 'last_seen_at' => '2026-09-15T22:41:09Z', 'rating_as_of' => '2026-09-15T22:41:09Z'],
                    ],
                    'score' => 0.82,
                ],
            ],
            'furni' => [
                [
                    'classname' => 'throne',
                    'name' => 'Troon',
                    'name_hotel' => 'nl',
                    'type' => 'floor',
                    'category' => 'chair',
                    'line' => 'rare',
                    'capabilities' => ['tradeable' => true, 'rare' => false, 'ltd' => false, 'nft' => false, 'is_clothing' => false],
                    'release_year' => 2001,
                    'score' => 0.97,
                    'matched_name' => 'Troon',
                    'matched_hotel' => 'nl',
                ],
                [
                    'classname' => 'throne_gold',
                    'name' => 'Gouden Troon',
                    'name_hotel' => 'nl',
                    'type' => 'floor',
                    'category' => 'chair',
                    'line' => 'rare',
                    'capabilities' => ['tradeable' => true, 'rare' => true, 'ltd' => false, 'nft' => false, 'is_clothing' => false],
                    'release_year' => 2014,
                    'score' => 0.82,
                    'matched_name' => 'Gouden Troon',
                    'matched_hotel' => 'nl',
                ],
            ],
            'badges' => [
                [
                    'code' => 'ACH_Login1',
                    'name' => 'Dagelijkse bezoeker',
                    'description' => 'Je bent 1 dag ingelogd.',
                    'achievement' => ['base' => 'Login', 'level' => 1],
                    'image' => ['state' => 'available', 'format' => 'gif'],
                    'hotels' => ['nl', 'com', 'de'],
                    'score' => 0.88,
                    'matched_on' => 'name',
                    'matched_name' => 'Dagelijkse bezoeker',
                    'matched_hotel' => 'nl',
                ],
                [
                    'code' => 'ACH_Login2',
                    'name' => 'Daily visitor',
                    'description' => 'You logged in for 2 days.',
                    'achievement' => ['base' => 'Login', 'level' => 2],
                    'image' => ['state' => 'available', 'format' => 'gif'],
                    'hotels' => ['nl', 'com', 'de'],
                    'score' => 0.74,
                    'matched_on' => 'name',
                    'matched_name' => 'Daily visitor',
                    'matched_hotel' => 'com',
                ],
                [
                    'code' => 'TBU01',
                    'name' => null,
                    'description' => null,
                    'achievement' => null,
                    'image' => ['state' => 'missing', 'format' => null],
                    'hotels' => ['com'],
                    'score' => 0.61,
                    'matched_on' => 'code',
                    'matched_name' => 'TBU01',
                    'matched_hotel' => null,
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function similarRows(): array
    {
        return [
            [
                'furni' => [
                    'classname' => 'sofa_silo',
                    'name' => 'Silo Bank',
                    'name_hotel' => 'nl',
                    'type' => 'floor',
                    'category' => 'sofa',
                    'line' => 'silo',
                    'capabilities' => ['tradeable' => true, 'rare' => false, 'ltd' => false, 'nft' => false, 'is_clothing' => false],
                    'release_year' => 2012,
                ],
                'score' => 0.8,
                'reasons' => ['same_category', 'price_band', 'co_listed'],
                'price' => [
                    'hotel' => 'nl',
                    'state' => 'priced',
                    'current_price' => 135,
                    'average_price' => 140,
                    'sold_count' => null,
                    'open_offers' => 9,
                    'freshness' => ['as_of' => '2026-09-28T10:11:02Z', 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => 60, 'next_expected_at' => null, 'age_s' => 41, 'verified_at' => null],
                ],
            ],
            [
                'furni' => [
                    'classname' => 'chair_norja',
                    'name' => 'Norja Stoel',
                    'name_hotel' => 'nl',
                    'type' => 'floor',
                    'category' => 'sofa',
                    'line' => 'norja',
                    'capabilities' => ['tradeable' => true, 'rare' => false, 'ltd' => false, 'nft' => false, 'is_clothing' => false],
                    'release_year' => 2009,
                ],
                'score' => 0.45,
                'reasons' => ['same_category', 'same_release'],
                'price' => null,
            ],
        ];
    }

    /**
     * The hotel-wide search on `$hotel` (`/hotels/{hotel}/search`): the kinds named by `types` (all five by
     * default), at most `limit` (default 5) hits each, cost 1 to 3 as the contract prices it.
     *
     * @param array<string, string> $query `q`, `types`, `limit`
     */
    public static function hotelSearch(string $hotel = 'nl', array $query = []): Response
    {
        $text = (string) ($query['q'] ?? 'ana');
        if (mb_strlen($text) < 2 || mb_strlen($text) > 80) {
            return MockResponse::problem(400, 'invalid-parameter', '`q` must be 2 to 80 characters.', ['param' => 'q'], ['Cache-Control' => 'no-store']);
        }
        $kinds = self::KINDS;
        if (isset($query['types'])) {
            $named = explode(',', $query['types']);
            if (array_diff($named, self::KINDS) !== []) {
                return MockResponse::problem(400, 'invalid-parameter', '`types` is a comma list of users, groups, rooms, furni, badges.', ['param' => 'types'], ['Cache-Control' => 'no-store']);
            }
            $kinds = array_values(array_intersect(self::KINDS, $named));
        }
        if ($kinds === []) {
            return MockResponse::problem(400, 'invalid-parameter', '`types` names no kind.', ['param' => 'types'], ['Cache-Control' => 'no-store']);
        }
        $limit = max(1, min(10, (int) ($query['limit'] ?? 5)));
        if ($text === self::ALL_KINDS_FAIL) {
            return MockResponse::problem(503, 'temporarily-unavailable', 'Every requested section failed.', [], ['Retry-After' => '5', 'Cache-Control' => 'no-store']);
        }

        $held = self::hits();
        $data = [];
        $groups = [];
        $freshness = [];
        $failed = false;
        foreach ($kinds as $kind) {
            $fast = $kind === 'users' || $kind === 'groups';
            $freshness[$kind] = ['as_of' => '2026-09-17T10:05:00Z', 'as_of_kind' => $fast ? 'computed' : 'observed', 'cadence_class' => $fast ? 'warm' : 'batch', 'cadence_s' => $fast ? 900 : 14400];
            if ($text === self::ONE_KIND_TIMES_OUT && $kind === 'rooms') {
                $data[$kind] = null;
                $groups[$kind] = ['state' => 'unavailable', 'reason' => 'section-timeout', 'detail' => 'The rooms search did not finish within its 1 s budget.'];
                $failed = true;

                continue;
            }
            $all = $text === self::NO_MATCH ? [] : $held[$kind];
            $own = str_replace('{hotel}', $hotel, self::OWN_SEARCH[$kind]);
            $data[$kind] = [
                'items' => array_slice($all, 0, $limit),
                'has_more' => count($all) > $limit,
                'search_url' => 'https://api.furni.info/v1/'.$own.'?q='.rawurlencode($text).($kind === 'furni' || $kind === 'badges' ? '&hotel='.$hotel : '').'&limit=25',
            ];
            $groups[$kind] = $all === [] ? ['state' => 'known_empty', 'reason' => 'no-match'] : ['state' => 'available'];
        }
        $dearest = max(array_map(static fn(string $k): int => in_array($k, ['users', 'groups', 'rooms'], true) ? 2 : 1, $kinds));
        $cost = min(3, $dearest + (count($kinds) >= 3 ? 1 : 0));
        $availability = ['state' => 'available'] + ($failed ? ['complete' => false, 'reason' => 'section-unavailable'] : []) + ['groups' => $groups];
        $meta = [
            'generated_at' => '2026-09-17T10:15:02Z',
            'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T10:05:00Z', 'as_of_kind' => 'computed', 'cadence_class' => array_intersect($kinds, ['users', 'groups']) !== [] ? 'warm' : 'batch', 'cadence_s' => 900, 'next_expected_at' => '2026-09-17T10:20:00Z', 'age_s' => 602, 'groups' => $freshness],
            'provenance' => ['default' => 'fact'],
            'availability' => $availability,
            'method' => ['name' => 'hotel-search', 'version' => '2026.12', 'url' => 'https://furni.info/docs/methods/hotel-search'],
        ];
        $cache = $failed ? 'no-store' : (array_intersect($kinds, ['users', 'groups']) !== [] ? self::WARM : self::BATCH);

        return self::answer($data, $meta, $cost, $cache);
    }

    /**
     * The badge search (`/badges/search`): up to `limit` (default 15) of three badges, localized to `hotel`
     * when it is given; {@see NO_MATCH} finds nothing.
     *
     * @param array<string, string> $query `q`, `hotel`, `limit`
     */
    public static function badgeSearch(array $query = []): Response
    {
        $text = (string) ($query['q'] ?? 'login');
        if (mb_strlen($text) < 2 || mb_strlen($text) > 80) {
            return MockResponse::problem(400, 'invalid-parameter', '`q` must be 2 to 80 characters.', ['param' => 'q'], ['Cache-Control' => 'no-store']);
        }
        $limit = max(1, min(25, (int) ($query['limit'] ?? 15)));
        $rows = array_slice($text === self::NO_MATCH ? [] : self::hits()['badges'], 0, $limit);
        $meta = ['generated_at' => '2026-09-17T10:15:02Z']
            + (isset($query['hotel']) ? ['hotel' => $query['hotel']] : [])
            + [
                'freshness' => ['as_of' => '2026-09-17T08:12:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 14400, 'next_expected_at' => '2026-09-17T12:12:00Z', 'age_s' => 8000],
                'provenance' => ['default' => 'fact', 'fields' => ['achievement' => 'derived', 'score' => 'derived', 'matched_on' => 'derived', 'matched_name' => 'derived', 'matched_hotel' => 'derived']],
                'availability' => $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-match'] : ['state' => 'available'],
                'page' => ['count' => count($rows), 'limit' => $limit, 'next_cursor' => null],
                'method' => ['name' => 'badge-search', 'version' => '2026.12', 'url' => 'https://furni.info/docs/methods/badge-search'],
            ];

        return self::answer($rows, $meta, 1, self::BATCH);
    }

    /**
     * Items similar to `$classname` (`/furni/{cn}/similar`): two, the first with a price head when `hotel` is
     * given; {@see LONELY} has none (`known_empty`, `no-similar-items`); any other unknown classname is a 404
     * only for {@see UNKNOWN}.
     *
     * @param array<string, string> $query `hotel`, `limit`
     */
    public static function similar(string $classname = 'throne', array $query = []): Response
    {
        if ($classname === self::UNKNOWN) {
            return MockResponse::problem(404, 'not-found', "No furni {$classname}.", [], ['Cache-Control' => 'no-store']);
        }
        $hotel = $query['hotel'] ?? null;
        $limit = max(1, min(25, (int) ($query['limit'] ?? 10)));
        $rows = $classname === self::LONELY ? [] : array_map(static fn(array $row): array => $hotel === null ? ['price' => null] + $row : $row, self::similarRows());
        $rows = array_slice($rows, 0, $limit);
        $meta = ['generated_at' => '2026-09-17T10:15:02Z']
            + ($hotel === null ? [] : ['hotel' => $hotel])
            + [
                'freshness' => ['as_of' => '2026-09-17T08:12:00Z', 'as_of_kind' => 'computed', 'cadence_class' => 'batch', 'cadence_s' => 14400, 'next_expected_at' => '2026-09-17T12:12:00Z', 'age_s' => 8000],
                'provenance' => ['default' => 'derived'],
                'availability' => $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-similar-items'] : ['state' => 'available'],
                'page' => ['count' => count($rows), 'limit' => $limit, 'next_cursor' => null],
                'method' => ['name' => 'similar-items', 'version' => '2026.12', 'url' => 'https://furni.info/docs/methods/similar-items'],
            ];

        return self::answer($rows, $meta, 2, 'public, max-age=14400, s-maxage=14400, stale-while-revalidate=28800');
    }

    /** A transport answering the three routes on every hotel, as described in the class description; any other route is a 404. */
    public static function transport(): MockTransport
    {
        return new MockTransport(static function (Request $request): Response {
            $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);

            return match (true) {
                preg_match('#^/hotels/([a-z]+)/search$#', $path, $m) === 1 => self::hotelSearch($m[1], $query),
                $path === '/badges/search' => self::badgeSearch($query),
                preg_match('#^/furni/([A-Za-z0-9_.*-]+)/similar$#', $path, $m) === 1 => self::similar($m[1], $query),
                default => MockResponse::problem(404, 'not-found', "SearchFixtures has no answer for {$path}."),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers. All are contract-valid; the SDK's contract suite
     * validates them.
     *
     * @return array<string, array{operation: string, response: Response}>
     */
    public static function all(): array
    {
        return [
            'hotelSearch' => ['operation' => 'hotels.search', 'response' => self::hotelSearch()],
            'hotelSearchTwoKinds' => ['operation' => 'hotels.search', 'response' => self::hotelSearch('nl', ['types' => 'badges,users', 'limit' => '1'])],
            'hotelSearchOnFi' => ['operation' => 'hotels.search', 'response' => self::hotelSearch('fi', ['types' => 'furni'])],
            'hotelSearchNoMatch' => ['operation' => 'hotels.search', 'response' => self::hotelSearch('nl', ['q' => self::NO_MATCH])],
            'hotelSearchOneKindTimesOut' => ['operation' => 'hotels.search', 'response' => self::hotelSearch('nl', ['q' => self::ONE_KIND_TIMES_OUT])],
            'badgeSearch' => ['operation' => 'badges.search', 'response' => self::badgeSearch(['hotel' => 'nl'])],
            'badgeSearchAcrossHotels' => ['operation' => 'badges.search', 'response' => self::badgeSearch(['limit' => '2'])],
            'badgeSearchNoMatch' => ['operation' => 'badges.search', 'response' => self::badgeSearch(['q' => self::NO_MATCH])],
            'similar' => ['operation' => 'furni.similar', 'response' => self::similar('throne', ['hotel' => 'nl'])],
            'similarWithoutHotel' => ['operation' => 'furni.similar', 'response' => self::similar()],
            'similarNothing' => ['operation' => 'furni.similar', 'response' => self::similar(self::LONELY)],
        ];
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta, int $cost, string $cacheControl): Response
    {
        $body = ['data' => $data, 'meta' => $meta];
        $headers = ['X-RateLimit-Cost' => (string) $cost, 'Cache-Control' => $cacheControl];
        if ($cacheControl !== 'no-store') {
            $headers['ETag'] = 'W/"c-'.md5((string) json_encode($body)).'"';
        }

        return MockResponse::json(200, $body, $headers);
    }
}
