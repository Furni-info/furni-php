<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid answers for tests: one hotel's card, its live presence and its presence series,
 * as real responses for {@see MockTransport}. The SDK's contract suite validates every one.
 *
 * ```php
 * $client = Furni::client('test-key', transport: HotelFixtures::transport());
 * $client->hotels()->get(Hotel::NL);                      // the card with its three summary groups
 * $client->hotel(Hotel::DE)->presence()->get();           // stale: confirmation-overdue
 * $client->hotel(Hotel::NL)->presence()->history()->page(); // a dense series: an empty bucket, the open one last
 * ```
 *
 * `$client->hotels()->with(HotelData::Presence)->list()` answers the nine hotels with the same
 * per-hotel cases. By hotel: **NL** everything collected; **DE** presence stale; **FI** a hotel added later (no card
 * statistics yet: `population` and `market` `summary-not-started`; activity not started); **TR** no
 * presence data yet (`presence-not-started`, history not retained). A history `from` before 2026 is
 * a range wholly before the series (`range-before-series`). Values are illustrations from schema 01.
 */
final class HotelFixtures
{
    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const NEAR = 'public, max-age=60, s-maxage=60, stale-while-revalidate=60';

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const HOTELS = ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'];

    private const NAMES = [
        'nl' => ['Habbo Netherlands', 'www.habbo.nl'], 'com' => ['Habbo', 'www.habbo.com'], 'de' => ['Habbo Deutschland', 'www.habbo.de'], 'es' => ['Habbo España', 'www.habbo.es'],
        'fr' => ['Habbo France', 'www.habbo.fr'], 'fi' => ['Habbo Suomi', 'www.habbo.fi'], 'it' => ['Habbo Italia', 'www.habbo.it'], 'br' => ['Habbo Brasil', 'www.habbo.com.br'], 'tr' => ['Habbo Türkiye', 'www.habbo.com.tr'],
    ];

    private const CARD_FRESHNESS = ['as_of' => '2026-09-17T10:10:00Z', 'as_of_kind' => 'computed', 'cadence_class' => 'warm', 'cadence_s' => 300, 'next_expected_at' => '2026-09-17T10:15:00Z', 'age_s' => 302];

    private const CARD_PROVENANCE = ['default' => 'fact', 'groups' => ['lanes' => 'observed', 'population' => 'derived', 'activity' => 'derived', 'presence' => 'observed', 'market' => 'derived']];

    private function __construct() {}

    // --- the card ------------------------------------------------------------------------------

    /**
     * One hotel's card with the groups asked for (the three summary groups by default).
     *
     * @param list<string> $include
     */
    public static function card(string $hotel = 'nl', array $include = ['activity', 'market', 'population']): Response
    {
        [$card, $groups] = self::summary($hotel, $include);
        $availability = $groups === [] ? ['state' => 'available'] : ['state' => 'available', 'groups' => $groups];

        return self::answer($card, [
            'generated_at' => '2026-09-17T10:15:02Z', 'hotel' => $hotel,
            'freshness' => $hotel === 'fi'
                ? ['as_of' => '2026-09-17T10:14:02Z', 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => null, 'next_expected_at' => null, 'age_s' => 60]
                : self::CARD_FRESHNESS,
            'provenance' => self::CARD_PROVENANCE,
            'availability' => $availability,
            'method' => ['name' => 'hotel-summary', 'version' => '2026.09', 'url' => 'https://furni.info/docs/methods/hotel-summary'],
        ], self::WARM, in_array('presence', $include, true) ? 2 : 1);
    }

    /**
     * The nine hotels (`/hotels`) with the groups asked for (none by default: the list has no
     * default embed). Each group has one state for the whole list: a group some hotels lack is
     * `available` with `complete: false` and their reason; presence is also `stale` (DE), so its
     * `detail` carries the completeness slug.
     *
     * @param list<string> $include
     */
    public static function hotels(array $include = ['presence']): Response
    {
        $rows = [];
        $missing = [];
        foreach (self::HOTELS as $hotel) {
            [$row, $groups] = self::summary($hotel, $include);
            $rows[] = $row;
            foreach ($groups as $group => $state) {
                if ($state['state'] === 'not_collected') {
                    $missing[$group][$state['reason']] = $hotel;
                }
            }
        }
        $groups = [];
        foreach ($include as $group) {
            $reason = array_key_first($missing[$group] ?? []);
            $stale = $group === 'presence';
            $groups[$group] = match (true) {
                $reason !== null && $stale => ['state' => 'stale', 'reason' => 'confirmation-overdue', 'detail' => $reason, 'complete' => false],
                $reason !== null => ['state' => 'available', 'complete' => false, 'reason' => $reason, 'detail' => 'Not on '.strtoupper((string) $missing[$group][$reason]).' yet.'],
                $stale => ['state' => 'stale', 'reason' => 'confirmation-overdue'],
                default => ['state' => 'available'],
            };
        }
        $availability = $groups === [] ? ['state' => 'available'] : ['state' => 'available', 'groups' => $groups];

        return self::answer($rows, [
            'generated_at' => '2026-09-17T10:15:02Z',
            'freshness' => self::CARD_FRESHNESS,
            'provenance' => self::CARD_PROVENANCE,
            'availability' => $availability,
            'page' => ['count' => count($rows), 'limit' => 50, 'next_cursor' => null],   // one bounded page, no total
        ], self::NEAR, in_array('presence', $include, true) ? 2 : 1);
    }

    /**
     * One hotel's summary with the asked groups, and the state of each group it lacks.
     *
     * @param list<string> $include
     *
     * @return array{0: array<string, mixed>, 1: array<string, array{state: string, reason: string}>}
     */
    private static function summary(string $hotel, array $include): array
    {
        $late = $hotel === 'fi';
        $noPresence = $hotel === 'tr';
        $groups = [];
        $data = ['population' => null, 'activity' => null, 'presence' => null, 'market' => null];
        if (in_array('population', $include, true)) {
            $late ? $groups['population'] = ['state' => 'not_collected', 'reason' => 'summary-not-started']
                : $data['population'] = ['tracked_users' => 412000, 'public_profiles' => 301000, 'new_users_24h' => 2140, 'as_of' => '2026-09-17T10:00:00Z'];
        }
        if (in_array('market', $include, true)) {
            $late ? $groups['market'] = ['state' => 'not_collected', 'reason' => 'summary-not-started']
                : $data['market'] = ['trades_24h' => null, 'credit_volume_24h' => null, 'priced_items' => 12950, 'open_offers' => 8812, 'as_of' => '2026-09-17T10:08:12Z'];
        }
        if (in_array('activity', $include, true)) {
            $late ? $groups['activity'] = ['state' => 'not_collected', 'reason' => 'active-counts-not-started']
                : $data['activity'] = ['active_24h' => 18200, 'active_7d' => 61400, 'as_of' => '2026-09-17T10:10:00Z'];
        }
        if (in_array('presence', $include, true)) {
            match (true) {
                $noPresence => $groups['presence'] = ['state' => 'not_collected', 'reason' => 'presence-not-started'],
                $hotel === 'de' => [$data['presence'], $groups['presence']] = [self::snapshotData($hotel), ['state' => 'stale', 'reason' => 'confirmation-overdue']],
                default => $data['presence'] = self::snapshotData($hotel),
            };
        }
        [$name, $domain] = self::NAMES[$hotel];
        $card = ['hotel' => $hotel, 'name' => $name, 'domain' => $domain, 'lanes' => [
            ['dataset' => 'prices', 'state' => 'collected', 'cadence_class' => 'near_realtime', 'since' => '2023-11-11', 'last_success_at' => '2026-09-17T10:14:02Z'],
            ['dataset' => 'presence', 'state' => $noPresence ? 'not_collected' : 'collected', 'cadence_class' => 'near_realtime', 'since' => $noPresence ? null : '2026-09-17', 'last_success_at' => $noPresence ? null : '2026-09-17T10:14:50Z'],
        ]] + $data;

        return [$card, $groups];
    }

    // --- live presence -------------------------------------------------------------------------

    /** NL's live presence: available. */
    public static function presence(): Response
    {
        return self::presenceOn('nl', ['state' => 'available']);
    }

    /** DE's live presence, the newest confirmation more than five minutes old: `stale` (`confirmation-overdue`), still served. */
    public static function presenceStale(): Response
    {
        return self::presenceOn('de', ['state' => 'stale', 'reason' => 'confirmation-overdue', 'detail' => 'The newest presence confirmation is older than 5 minutes.']);
    }

    /** TR has no presence data yet: `not_collected` (`presence-not-started`), no data (the SDK throws DataUnavailableException). */
    public static function presenceNotStarted(): Response
    {
        return self::answer(null, self::presenceMeta('tr', ['state' => 'not_collected', 'reason' => 'presence-not-started']), self::NEAR);
    }

    // --- the series ----------------------------------------------------------------------------

    /** NL hourly: a full bucket, an empty one (`samples` 0, every field null) and the open one last. */
    public static function history(): Response
    {
        return self::series([
            self::point('2026-09-17T18:00:00Z', 812, 861, 690, 842, 42, 'closed'),
            self::point('2026-09-17T19:00:00Z', null, null, null, null, 0, 'closed'),
            self::point('2026-09-17T20:00:00Z', 903, 951, 741, 910, 14, 'observed'),
        ], ['state' => 'available']);
    }

    /** A range wholly before the series start: `known_empty` (`range-before-series`). */
    public static function historyBeforeSeries(): Response
    {
        return self::series([], ['state' => 'known_empty', 'reason' => 'range-before-series']);
    }

    /** TR has no retained sample: `not_collected` (`presence-history-not-retained`), no data. */
    public static function historyNotRetained(): Response
    {
        return self::answer(null, self::historyMeta('tr', ['state' => 'not_collected', 'reason' => 'presence-history-not-retained']), self::BATCH, 2);
    }

    // --- transports ----------------------------------------------------------------------------

    /** A transport answering the routes for NL, DE, FI and TR (see the class description); any other route is a 404. */
    public static function transport(): MockTransport
    {
        return new MockTransport(static function (Request $request): Response {
            $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);
            if ($path === '/hotels') {
                return self::hotels(($query['include'] ?? '') === '' ? [] : explode(',', (string) $query['include']));
            }
            if (preg_match('#^/hotels/(nl|de|fi|tr)$#', $path, $m) === 1) {
                $include = ($query['include'] ?? '') === '' ? ['activity', 'market', 'population'] : explode(',', (string) $query['include']);

                return self::card($m[1], $include);
            }

            return match (true) {
                $path === '/hotels/nl/presence' => self::presence(),
                $path === '/hotels/de/presence' => self::presenceStale(),
                $path === '/hotels/tr/presence' => self::presenceNotStarted(),
                $path === '/hotels/tr/presence/history' => self::historyNotRetained(),
                $path === '/hotels/nl/presence/history' => isset($query['from']) && (string) $query['from'] < '2026' ? self::historyBeforeSeries() : self::history(),
                default => MockResponse::problem(404, 'not-found', "HotelFixtures has no answer for {$path}."),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers; all contract-valid.
     *
     * @return array<string, array{operation: string, response: Response}>
     */
    public static function all(): array
    {
        return [
            'card' => ['operation' => 'hotels.show', 'response' => self::card()],
            'card(all)' => ['operation' => 'hotels.show', 'response' => self::card('nl', ['activity', 'market', 'population', 'presence'])],
            'card(de, presence)' => ['operation' => 'hotels.show', 'response' => self::card('de', ['presence'])],
            'card(fi)' => ['operation' => 'hotels.show', 'response' => self::card('fi')],
            'card(tr, presence)' => ['operation' => 'hotels.show', 'response' => self::card('tr', ['presence'])],
            'hotels' => ['operation' => 'hotels.index', 'response' => self::hotels()],
            'hotels(all)' => ['operation' => 'hotels.index', 'response' => self::hotels(['activity', 'market', 'population', 'presence'])],
            'hotels(none)' => ['operation' => 'hotels.index', 'response' => self::hotels([])],
            'presence' => ['operation' => 'hotels.presence', 'response' => self::presence()],
            'presenceStale' => ['operation' => 'hotels.presence', 'response' => self::presenceStale()],
            'presenceNotStarted' => ['operation' => 'hotels.presence', 'response' => self::presenceNotStarted()],
            'history' => ['operation' => 'presence.history', 'response' => self::history()],
            'historyBeforeSeries' => ['operation' => 'presence.history', 'response' => self::historyBeforeSeries()],
            'historyNotRetained' => ['operation' => 'presence.history', 'response' => self::historyNotRetained()],
        ];
    }

    // --- building blocks -----------------------------------------------------------------------

    private const METHOD = ['name' => 'presence-estimate', 'version' => '2026.09', 'url' => 'https://furni.info/docs/methods/presence-estimate'];

    /** @return array<string, mixed> */
    private static function snapshotData(string $hotel): array
    {
        return [
            'hotel' => $hotel,
            'online' => ['confirmed' => 612, 'estimated' => 790, 'capture_ratio' => 0.77, 'window_s' => 900, 'sample_n' => 412],
            'rooms' => ['open_floor' => 1402, 'all_rooms' => 1488, 'room_count' => 311],
            'timing' => ['detected_at' => '2026-09-17T10:14:50Z', 'occurred_at' => null, 'basis' => 'poll', 'earliest' => '2026-09-17T10:13:15Z', 'latest' => '2026-09-17T10:14:50Z'],
            'population' => ['scope' => 'presence_set', 'size' => 19876, 'of' => 412000, 'share' => 0.048, 'as_of' => '2026-09-17T10:14:50Z'],
            'method' => self::METHOD,
        ];
    }

    /** @param array<string, mixed> $availability */
    private static function presenceOn(string $hotel, array $availability): Response
    {
        return self::answer(self::snapshotData($hotel), self::presenceMeta($hotel, $availability), self::NEAR);
    }

    /**
     * @param array<string, mixed> $availability
     *
     * @return array<string, mixed>
     */
    private static function presenceMeta(string $hotel, array $availability): array
    {
        return [
            'generated_at' => '2026-09-17T10:15:02Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T10:14:50Z', 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => 120, 'next_expected_at' => '2026-09-17T10:16:50Z', 'age_s' => 12],
            'provenance' => ['default' => 'observed', 'fields' => ['online.estimated' => 'derived', 'online.capture_ratio' => 'derived']],
            'availability' => $availability,
            'method' => self::METHOD,
        ];
    }

    /** @return array<string, mixed> */
    private static function point(string $start, ?int $floor, ?int $all, ?int $confirmed, ?int $estimated, int $samples, string $kind): array
    {
        return ['bucket_start' => $start, 'bucket_s' => 3600, 'open_floor' => $floor, 'all_rooms' => $all, 'confirmed' => $confirmed, 'estimated' => $estimated, 'samples' => $samples,
            'freshness' => ['as_of' => $start, 'as_of_kind' => $kind, 'cadence_class' => 'batch', 'cadence_s' => 3600, 'next_expected_at' => null, 'age_s' => 0]];
    }

    /**
     * @param list<array<string, mixed>> $points
     * @param array<string, mixed>       $availability
     */
    private static function series(array $points, array $availability): Response
    {
        return self::answer($points, self::historyMeta('nl', $availability) + ['page' => ['count' => count($points), 'limit' => 500, 'next_cursor' => null]], self::BATCH, 2);
    }

    /**
     * @param array<string, mixed> $availability
     *
     * @return array<string, mixed>
     */
    private static function historyMeta(string $hotel, array $availability): array
    {
        return [
            'generated_at' => '2026-09-17T20:31:02Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T20:30:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 3600, 'next_expected_at' => null, 'age_s' => 62],
            'provenance' => ['default' => 'observed', 'fields' => ['estimated' => 'derived']],
            'availability' => $availability,
            'coverage' => ['dataset' => 'presence_history', 'hotels' => self::HOTELS, 'since' => '2026-09-17', 'cadence_class' => 'batch'],
            'method' => self::METHOD,
        ];
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta, string $cacheControl, int $cost = 1): Response
    {
        $body = ['data' => $data, 'meta' => $meta];

        return MockResponse::json(200, $body, ['X-RateLimit-Cost' => (string) $cost, 'Cache-Control' => $cacheControl, 'ETag' => 'W/"c-'.md5((string) json_encode($body)).'"']);
    }
}
