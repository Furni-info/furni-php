<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid badge answers for tests: real responses for {@see MockTransport}, so a site's
 * badge pages run through the SDK's real query path without the network. The SDK's contract suite
 * validates every one of them against the contract.
 *
 * ```php
 * $client = Furni::client('test-key', transport: BadgeFixtures::transport());
 * $client->badges()->page();                                         // the global list: facet null
 * $client->hotel(Hotel::NL)->badges()->filter(rarity: RarityTier::Legendary)->page();
 * $client->hotel(Hotel::NL)->badges()->item(BadgeFixtures::LOGIN)->owners()->take(20)->list();
 * ```
 *
 * Coverage (the case list the reference fansite renders):
 * - the list: with a hotel every row has its facet ({@see LOGIN} official count and tier,
 *   {@see UNCOUNTED} with neither: never fetched, `0` observed counts), an achievement badge, the
 *   filters `q`, `achievement`, `rarity` and `changed_since` narrowing, every sort, `no-match`, and
 *   {@see PER_PAGE} rows per page with a `next_cursor`; without a hotel `facet` is null;
 *   `transport(art: false)`: group `image` `not_collected` (`badge-art-not-mirrored`), `image` null;
 * - one badge: the full detail (no groups:),
 *   `badge-not-on-hotel` for {@see REGIONAL} on any hotel but NL, COM and DE (facet null, the reason
 *   in `meta()`), and a 404 for an unknown code;
 * - owners: a sample of 20 public players with its population (`sampled`), `random` in another
 *   order than `first_seen`, `no-observed-owners` ({@see UNCOUNTED}), and `badge-not-on-hotel`
 *   (`data: null`, {@see ownersNotOnHotel()}).
 *
 * Every hotel is answered (badges exist on all nine), with that hotel's code in `meta` and facets.
 * Sorts follow the grammar: ascending, so `official_owners` is fewest first, `first_seen`
 * oldest first; `-` reverses each. Nulls stay last in both directions, and `code` breaks ties in
 * the sort's direction. Codes are the contract's examples or plainly
 * invented (`FX…`); players are invented.
 *
 * @phpstan-type BadgeRow array{code: string, name: string, description: string, achievement: array<string, mixed>|null, image: array<string, mixed>|null, hotels: list<string>, facet: array<string, mixed>|null}
 */
final class BadgeFixtures
{
    /** An achievement badge on every hotel, with an official count and a tier (the contract's example). */
    public const LOGIN = 'ACH_Login1';

    /** A badge on NL, COM and DE only (the contract's example): `badge-not-on-hotel` elsewhere. */
    public const REGIONAL = 'TBU01';

    /** A badge whose official count was never fetched (count and tier null), nobody observed holding it. */
    public const UNCOUNTED = 'FXNEW01';

    /**
     * An `ACH_` code without a level number: `achievement {base, level: null}`. Served by
     * `badge()` and the transport's `/badges/{code}` only, so the hotel list keeps its five rows.
     */
    public const LEVEL_LESS = 'ACH_FxGuidebook';

    /** A badge with an official owner count and a first sighting (it is the "group" fixture of the older rounds). */
    public const GROUP_BADGE = 'FXGRP01';

    /** Rows per fixture page, so the hotel list has a second page. */
    public const PER_PAGE = 3;

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const WARM = 'public, max-age=300, s-maxage=300, stale-while-revalidate=600';

    private const HOTELS = ['nl', 'com', 'de', 'es', 'fr', 'fi', 'it', 'br', 'tr'];

    private const PROVENANCE = ['default' => 'fact', 'fields' => ['achievement' => 'derived', 'facet.rarity_tier' => 'derived'], 'groups' => ['facet.observed' => 'observed']];

    private const OWNER_NOTE = 'A sample of the players whose badge sets we have collected. Ordering is by our first sighting, which mostly reflects when each player was first collected, not when the badge was earned.';

    private const PLAYERS = ['Example-Copperwind', 'Example-Tallowby', 'Example-Mosswick', 'Example-Quillbeck', 'Example-Lanternmoss', 'Example-Emberlane', 'Example-Driftwool', 'Example-Pebblecrest', 'Example-Thistlebrook', 'Example-Marrowfen',
        'Example-Saltmarrow', 'Example-Fennwhistle', 'Example-Glimmerdale', 'Example-Ashgrove', 'Example-Rookwhistle', 'Example-Brambleshaw', 'Example-Cinderloft', 'Example-Willowmere', 'Example-Larkspurr', 'Example-Gorsefield'];

    // --- the list ------------------------------------------------------------------------------

    /**
     * `/badges`, filtered and sorted as the server does; with a hotel every row has its facet there.
     *
     * @param array<string, string> $query the request's query, as sent
     */
    public static function badges(array $query = ['hotel' => 'nl'], bool $art = true): Response
    {
        $hotel = $query['hotel'] ?? null;
        $rows = array_values(array_filter(self::rows($hotel, $art), static fn(array $b): bool => self::matches($b, $query)));
        $sort = $query['sort'] ?? 'code';
        $direction = str_starts_with($sort, '-') ? -1 : 1;
        $field = ltrim($sort, '-');
        usort($rows, static function (array $a, array $b) use ($field, $direction): int {
            [$ka, $kb] = [self::sortKey($a, $field), self::sortKey($b, $field)];
            if (($ka[0] === null) !== ($kb[0] === null)) {
                return $ka[0] === null ? 1 : -1;   // a null value stays last, whichever the direction
            }

            return $direction * ($ka <=> $kb);
        });
        $limit = (int) ($query['limit'] ?? 50);
        $offset = (int) ltrim($query['cursor'] ?? 'o0', 'o');
        $size = min($limit, self::PER_PAGE);
        $slice = array_slice($rows, $offset, $size);
        $meta = self::meta($hotel, $rows === [] ? ['state' => 'known_empty', 'reason' => 'no-match'] : ['state' => 'available'], $art, $hotel === null ? 86400 : 1800);
        $meta['page'] = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $offset + $size < count($rows) ? 'o'.($offset + $size) : null, 'total' => count($rows)];

        return self::answer($slice, $meta, 2);
    }

    /** No badge matches: `known_empty` `no-match`. */
    public static function badgesNoMatch(): Response
    {
        return self::badges(['hotel' => 'nl', 'q' => 'fixture-nothing']);
    }

    /** The global list (no hotel): every row's `facet` is null. */
    public static function badgesGlobal(): Response
    {
        return self::badges([]);
    }

    /** No art mirror is held: group `image` `not_collected`, `image` null on every row. */
    public static function badgesWithoutArt(): Response
    {
        return self::badges(['hotel' => 'nl'], art: false);
    }

    // --- one badge -----------------------------------------------------------------------------

    /** `/badges/{code}`; a code the hotel lacks has `facet` null and `badge-not-on-hotel` in `meta`. */
    public static function badge(string $code = self::GROUP_BADGE, ?string $hotel = 'nl', bool $art = true): Response
    {
        $image = $art ? ['state' => 'available', 'format' => 'gif'] : null;
        $levelLess = self::row(self::LEVEL_LESS, 'Gidsboek', 'Het gidsboek gelezen.', ['base' => self::LEVEL_LESS, 'level' => null], $image, self::HOTELS);
        $row = array_values(array_filter([...self::rows(null, $art), $levelLess], static fn(array $b): bool => $b['code'] === $code))[0] ?? null;
        if ($row === null) {
            return self::unknown($code);
        }
        $onHotel = $hotel === null || in_array($hotel, $row['hotels'], true);
        $row['facet'] = $hotel !== null && $onHotel ? self::facet($code, $hotel) : null;
        $groups = $onHotel ? [] : ['facet' => ['state' => 'not_covered', 'reason' => 'badge-not-on-hotel']];

        return self::answer($row, self::meta($hotel, ['state' => 'available'], $art, 86400, $groups));
    }

    /** {@see REGIONAL} on FI: the code exists, not on this hotel. */
    public static function badgeNotOnHotel(): Response
    {
        return self::badge(self::REGIONAL, 'fi');
    }

    /** An unknown code: 404. */
    public static function unknown(string $code = 'FXNOSUCH'): Response
    {
        return MockResponse::problem(404, 'not-found', "No badge {$code}.");
    }

    // --- owners --------------------------------------------------------------------------------

    /**
     * The owner sample of {@see LOGIN} (20 players); `sort=random` is a fixed shuffle, `-first_seen`
     * the reverse; {@see UNCOUNTED} has none (`no-observed-owners`); a badge the hotel lacks is
     * `not_covered`.
     *
     * @param array<string, string> $query
     */
    public static function owners(string $code = self::LOGIN, array $query = ['hotel' => 'nl']): Response
    {
        $hotel = $query['hotel'] ?? 'nl';
        $row = array_values(array_filter(self::rows(null, true), static fn(array $b): bool => $b['code'] === $code))[0] ?? null;
        if ($row === null) {
            return self::unknown($code);
        }
        $owners = match (true) {
            ! in_array($hotel, $row['hotels'], true), $code !== self::LOGIN => [],
            default => self::ownerRows($hotel),
        };
        $owners = match ($query['sort'] ?? 'first_seen') {
            '-first_seen' => array_reverse($owners),
            'random' => array_merge(...array_map(null, array_slice($owners, 10), array_slice($owners, 0, 10))),
            default => $owners,
        };
        $limit = (int) ($query['limit'] ?? 20);
        $slice = array_slice(array_values(array_filter($owners)), 0, $limit);
        $availability = match (true) {
            ! in_array($hotel, $row['hotels'], true) => ['state' => 'not_covered', 'reason' => 'badge-not-on-hotel'],
            $slice === [] => ['state' => 'known_empty', 'reason' => 'no-observed-owners'],
            default => ['state' => 'available'],
        };
        $meta = ['generated_at' => '2026-09-17T10:00:00Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T09:30:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'warm', 'cadence_s' => 1800, 'next_expected_at' => '2026-09-17T10:00:00Z', 'age_s' => 1800],
            'provenance' => ['default' => 'fact', 'fields' => ['first_seen_at' => 'observed', 'timing' => 'observed']], 'availability' => $availability];
        if ($availability['state'] === 'not_covered') {
            return self::answer(null, $meta, 1, self::WARM);   // data null, no page
        }
        // `of` and `share` are both present (share = size / of) or both omitted.
        $meta['population'] = ['scope' => 'sampled', 'size' => count($slice), 'as_of' => '2026-09-17T09:30:00Z', 'note' => self::OWNER_NOTE]
            + ($code === self::LOGIN ? ['of' => 1834, 'share' => round(count($slice) / 1834, 4)] : []);
        $meta['page'] = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => null];

        return self::answer($slice, $meta, 1, self::WARM);
    }

    /** Nobody observed holding {@see UNCOUNTED}: `known_empty` `no-observed-owners`. */
    public static function ownersNone(): Response
    {
        return self::owners(self::UNCOUNTED);
    }

    /**
     * {@see REGIONAL}'s owners on FI: `not_covered` `badge-not-on-hotel`, `data: null` and no page.
     */
    public static function ownersNotOnHotel(): Response
    {
        return self::owners(self::REGIONAL, ['hotel' => 'fi']);
    }

    // --- transports ----------------------------------------------------------------------------

    /**
     * A transport answering `/badges`, `/badges/{code}` and `/badges/{code}/owners` on every hotel
     * as described in the class description. `art: false` serves no art mirror. Any other route,
     * and any unknown code, is a 404.
     */
    public static function transport(bool $art = true): MockTransport
    {
        return new MockTransport(static function (Request $request) use ($art): Response {
            $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
            $query = MockTransport::queryOf($request);

            return match (true) {
                $path === '/badges' => self::badges($query, $art),
                preg_match('#^/badges/([A-Za-z0-9_.-]+)/owners$#', $path, $m) === 1 => self::owners($m[1], $query),
                preg_match('#^/badges/([A-Za-z0-9_.-]+)$#', $path, $m) === 1 => self::badge($m[1], $query['hotel'] ?? null, $art),
                default => MockResponse::problem(404, 'not-found', "BadgeFixtures has no answer for {$path}."),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers and whether the pinned contract accepts
     * it (one is ahead of it: owners `data: null`). The SDK's contract suite validates the valid
     * ones and proves the other fails only for that reason.
     *
     * @return array<string, array{operation: string, response: Response, contractValid: bool}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (['badges' => 'badges.index', 'badgesNoMatch' => 'badges.index', 'badgesGlobal' => 'badges.index', 'badgesWithoutArt' => 'badges.index',
            'badge' => 'badges.show', 'badgeNotOnHotel' => 'badges.show', 'unknown' => 'badges.show',
            'owners' => 'badges.owners', 'ownersNone' => 'badges.owners'] as $name => $operation) {
            $out[$name] = ['operation' => $operation, 'response' => self::$name(), 'contractValid' => true];
        }

        return $out + [
            'badgesPage2' => ['operation' => 'badges.index', 'response' => self::badges(['hotel' => 'nl', 'cursor' => 'o'.self::PER_PAGE]), 'contractValid' => true],
            'badgeGlobal' => ['operation' => 'badges.show', 'response' => self::badge(self::LOGIN, null), 'contractValid' => true],
            'badgeLevelLess' => ['operation' => 'badges.show', 'response' => self::badge(self::LEVEL_LESS), 'contractValid' => true],
            'ownersRandom' => ['operation' => 'badges.owners', 'response' => self::owners(self::LOGIN, ['hotel' => 'nl', 'sort' => 'random']), 'contractValid' => true],
            // Ahead of the pinned artifact (its null branch still requires meta.page).
            'ownersNotOnHotel' => ['operation' => 'badges.owners', 'response' => self::ownersNotOnHotel(), 'contractValid' => true],
        ];
    }

    // --- building blocks -----------------------------------------------------------------------

    /** @return list<BadgeRow> every badge row (with its facet when `$hotel` has the badge; only those rows then) */
    private static function rows(?string $hotel, bool $art): array
    {
        $image = $art ? ['state' => 'available', 'format' => 'gif'] : null;
        $rows = [
            self::row(self::LOGIN, 'Ingelogd I', 'Ingelogd op 1 dag.', ['base' => 'ACH_Login', 'level' => 1], $image, self::HOTELS),
            self::row(self::REGIONAL, 'Beierse Kerstbundel', 'Uit de Beierse kerstbundel.', null, $image, ['nl', 'com', 'de']),
            self::row(self::UNCOUNTED, 'Nieuwkomer', 'Een badge die nog niemand liet zien.', null, $image, self::HOTELS),
            self::row(self::GROUP_BADGE, 'Gildeteken', 'Het teken van een groep.', null, $image, self::HOTELS),
            self::row('FXLEG01', 'Gouden Vonk', 'Een zeldzame badge.', null, $art ? ['state' => 'missing', 'format' => null] : null, self::HOTELS),
        ];
        if ($hotel === null) {
            return $rows;
        }
        $out = [];
        foreach ($rows as $row) {
            if (in_array($hotel, $row['hotels'], true)) {
                $row['facet'] = self::facet($row['code'], $hotel);
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed>|null $achievement
     * @param array<string, mixed>|null $image
     * @param list<string>              $hotels
     *
     * @return BadgeRow
     */
    private static function row(string $code, string $name, string $description, ?array $achievement, ?array $image, array $hotels): array
    {
        return ['code' => $code, 'name' => $name, 'description' => $description, 'achievement' => $achievement, 'image' => $image, 'hotels' => $hotels, 'facet' => null];
    }

    /** @return array<string, mixed> a badge's facet on one hotel */
    private static function facet(string $code, string $hotel): array
    {
        [$official, $tier, $owners, $first, $last, $earners, $checked] = match ($code) {
            self::LOGIN => [1893211, 'common', 41022, '2026-08-07T10:00:00Z', '2026-09-17T09:31:00Z', 3120, '2026-09-10T02:11:00Z'],
            self::REGIONAL => [412, 'epic', 9, '2026-08-12T14:20:00Z', '2026-09-02T08:00:00Z', 1, '2026-09-14T11:00:00Z'],
            self::UNCOUNTED => [null, null, 0, null, null, 0, '2026-09-16T00:00:00Z'],
            self::GROUP_BADGE => [2210, 'rare', 140, '2026-08-09T12:00:00Z', '2026-09-15T18:00:00Z', 12, '2026-09-12T06:00:00Z'],
            default => [38, 'legendary', 2, '2026-08-20T20:00:00Z', '2026-08-30T20:00:00Z', 0, '2026-09-01T06:00:00Z'],
        };

        return ['hotel' => $hotel, 'official_owner_count' => $official, 'rarity_tier' => $tier,
            'observed' => ['owner_count' => $owners, 'first_seen_at' => $first, 'last_first_sighting_at' => $last, 'earners_30d' => $earners],
            'freshness' => ['as_of' => $checked, 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 604800, 'next_expected_at' => null, 'age_s' => 600000]];
    }

    /** @return list<array<string, mixed>> {@see LOGIN}'s owners on `$hotel`, by first sighting */
    private static function ownerRows(string $hotel): array
    {
        $out = [];
        foreach (self::PLAYERS as $i => $name) {
            $seen = sprintf('2026-08-%02dT%02d:00:00Z', 7 + $i, 8 + $i % 12);
            $out[] = ['user' => ['kind' => 'user', 'id' => sprintf('hh%s-fx%06d', $hotel, $i + 1), 'hotel' => $hotel, 'name' => $name, 'figure' => 'hr-3871-35.hd-3091-1370', 'motto' => '', 'gender' => $i % 2 === 0 ? 'M' : 'F', 'online' => $i % 3 === 0],
                'first_seen_at' => $seen, 'timing' => ['detected_at' => $seen, 'occurred_at' => null, 'basis' => 'first_sighting', 'earliest' => $i < 5 ? null : sprintf('2026-08-%02dT00:00:00Z', 6 + $i), 'latest' => $seen]];
        }

        return $out;
    }

    /**
     * @param BadgeRow              $badge
     * @param array<string, string> $query
     */
    private static function matches(array $badge, array $query): bool
    {
        $q = strtolower($query['q'] ?? '');
        $facet = is_array($badge['facet'] ?? null) ? $badge['facet'] : [];
        $changed = match ($badge['code']) {
            self::UNCOUNTED => '2026-09-16T00:00:00Z',
            self::GROUP_BADGE => '2026-09-12T06:00:00Z',
            default => '2026-08-20T00:00:00Z',
        };

        return match (true) {
            $q !== '' && ! str_contains(strtolower($badge['code'].' '.$badge['name']), $q) => false,
            isset($query['achievement']) && ($badge['achievement'] !== null) !== ($query['achievement'] === 'true') => false,
            isset($query['rarity']) && ($facet['rarity_tier'] ?? null) !== $query['rarity'] => false,
            isset($query['changed_since']) && $changed < $query['changed_since'] => false,
            default => true,
        };
    }

    /** @param BadgeRow $badge */
    private static function count(array $badge, string $field): ?int
    {
        $facet = is_array($badge['facet'] ?? null) ? $badge['facet'] : [];
        $value = $field === 'earners_30d' ? (is_array($facet['observed'] ?? null) ? ($facet['observed']['earners_30d'] ?? null) : null) : ($facet[$field] ?? null);

        return is_int($value) ? $value : null;
    }

    /**
     * A row's sort key: [value, code], with the value null when it is unknown.
     *
     * @param BadgeRow $badge
     *
     * @return array{0: int|string|null, 1?: string}
     */
    private static function sortKey(array $badge, string $field): array
    {
        return match ($field) {
            'name' => [$badge['name'], $badge['code']],
            'official_owners' => [self::count($badge, 'official_owner_count'), $badge['code']],
            'earners_30d' => [self::count($badge, 'earners_30d'), $badge['code']],
            'first_seen' => [self::firstSeen($badge), $badge['code']],
            default => [$badge['code']],
        };
    }

    /** @param BadgeRow $badge */
    private static function firstSeen(array $badge): ?string
    {
        $facet = is_array($badge['facet'] ?? null) ? $badge['facet'] : [];
        $first = is_array($facet['observed'] ?? null) ? ($facet['observed']['first_seen_at'] ?? null) : null;

        return is_string($first) ? $first : null;
    }

    /**
     * @param array<string, mixed>                $availability
     * @param array<string, array<string, string>> $groups
     *
     * @return array<string, mixed>
     */
    private static function meta(?string $hotel, array $availability, bool $art, int $cadence, array $groups = []): array
    {
        if (! $art) {
            $groups['image'] = ['state' => 'not_collected', 'reason' => 'badge-art-not-mirrored'];
        }
        if ($groups !== []) {
            $availability['groups'] = $groups;
        }
        $meta = ['generated_at' => '2026-09-17T10:00:00Z', 'hotel' => $hotel ?? 'nl',
            'freshness' => ['as_of' => '2026-09-17T09:30:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => $cadence, 'next_expected_at' => null, 'age_s' => 1800],
            'provenance' => self::PROVENANCE, 'availability' => $availability];
        if ($hotel !== null) {
            $meta['population'] = ['scope' => 'enriched_users', 'size' => 84210, 'of' => 2031400, 'share' => 0.041, 'as_of' => '2026-09-17T09:30:00Z'];
        } else {
            unset($meta['hotel']);
        }

        return $meta;
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta, int $cost = 1, string $cacheControl = self::BATCH): Response
    {
        $body = ['data' => $data, 'meta' => $meta];

        return MockResponse::json(200, $body, ['X-RateLimit-Cost' => (string) $cost, 'Cache-Control' => $cacheControl, 'ETag' => 'W/"c-'.md5((string) json_encode($body)).'"']);
    }
}
