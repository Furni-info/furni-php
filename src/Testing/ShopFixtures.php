<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Contract-valid shop answers for tests: real responses (status, headers, JSON body) for
 * {@see MockTransport}, so a site's shop pages run through the SDK's real query path without the
 * network. The SDK's contract suite validates every one of them against the contract.
 *
 * ```php
 * $client = Furni::client('test-key', transport: ShopFixtures::transport());
 * $shop = $client->hotel(Hotel::NL)->shop();
 * $shop->pages()->get();                                          // a nested tree
 * $shop->offers()->filter(currency: ShopCurrency::Diamonds)->page();
 * $client->hotel(Hotel::COM)->shop()->limited()->page();          // throws: only NL is observed
 *
 * $client = Furni::client('test-key', transport: ShopFixtures::transport(indexed: false, stale: true));
 * ```
 *
 * Coverage (the case list the reference fansite renders):
 * - pages: a nested tree with `publication_observed_at` (and a synthetic three-level one,
 *   {@see pagesDeep()}), the same pages flat with `parent_id`, an
 *   unindexed publication (`page_index` `not_collected`, `catalog-index-not-archived`: names,
 *   parents, icons, order and children null, flat whatever `flat` says);
 * - every page of the tree with its offers ({@see PAGE} for one), one with none ({@see EMPTY_PAGE},
 *   `page-has-no-offers`), and a 404 for any id outside the publication ({@see RENUMBERED_PAGE});
 * - offers: one on two pages, a bundle, products of every kind (a badge with its BadgeRef; bot,
 *   pet, effect and other with `furni` null), credits-only (`point_type` null), diamonds, duckets,
 *   `other` points (X11; only for `currency=other`, {@see offersOtherPoints()}), a free offer, club levels 0 and 1, `can_gift` true, false and null,
 *   every filter narrowing as the server does, `no-offers-match`, and a second page (`next_cursor`);
 * - limited: a few left, sold out, every sort, and `no-limited-offers` ({@see limitedNone()});
 * - history: {@see CHEST} closed, then open again after a price change, and an early interval
 *   (before 2026-08-04) with wide timing bounds; `never-in-shop-since-tracking` for any other
 *   classname; the 400 without one;
 * - state: `stale` (`shop-observation-overdue`) on every answer with `stale: true`, and
 *   `not_covered` (`hotel-shop-not-collected`, `data: null`) on every route of any hotel but NL.
 *
 * Classnames are the contract's examples ({@see CHEST}, {@see DRAGON}) or plainly invented
 * (`fixture_…`); prices and counts are illustrations, never claims about the live catalogue.
 */
final class ShopFixtures
{
    /** A page with offers (in the latest publication). */
    public const PAGE = 2019004;

    /** A page with no offers: `known_empty` `page-has-no-offers`. */
    public const EMPTY_PAGE = 2019050;

    /** A page id of an older publication: 404, the page was renumbered. */
    public const RENUMBERED_PAGE = 2017004;

    /** An item with a presence history (the contract's example classname). */
    public const CHEST = 'seaside_c26_chestb';

    /** A limited offer's item (the contract's example classname). */
    public const DRAGON = 'ltd26_golddragon';

    /** The publication every page id belongs to. */
    public const PUBLICATION = '2026-09-17T06:03:10Z';

    /** Offers per fixture page, so that the unfiltered list has a second page. */
    public const OFFERS_PER_PAGE = 5;

    private const BATCH = 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=3600';

    private const COVERAGE = ['dataset' => 'shop', 'hotels' => ['nl'], 'since' => '2026-05-01', 'cadence_class' => 'batch', 'note' => 'The in-game catalogue is observed on NL only, every six hours.'];

    private const LIMITED_PROVENANCE = ['default' => 'fact', 'fields' => ['sold_share' => 'derived', 'first_seen_at' => 'observed']];

    private const HISTORY_PROVENANCE = ['default' => 'fact', 'fields' => ['first_seen_at' => 'observed', 'last_seen_at' => 'observed', 'open' => 'observed', 'timing' => 'observed']];

    // --- pages ---------------------------------------------------------------------------------

    /** The page tree: two roots with children, and a root with none. */
    public static function pages(bool $stale = false): Response
    {
        $tree = [];
        foreach (self::pageRows() as $page) {
            if ($page['parent_id'] === null) {
                $page['children'] = array_map(static fn(array $c): array => $c + ['children' => []], array_values(array_filter(self::pageRows(), static fn(array $p): bool => $p['parent_id'] === $page['page_id'])));
                $tree[] = $page;
            }
        }

        return self::answer(['hotel' => 'nl', 'publication_observed_at' => self::PUBLICATION, 'pages' => $tree], self::meta(['default' => 'fact'], stale: $stale));
    }

    /** The same pages, flat, each with its `parent_id` (`children` null: the flat list does not nest). */
    public static function pagesFlat(bool $stale = false): Response
    {
        $pages = array_map(static fn(array $p): array => $p + ['children' => null], self::pageRows());

        return self::answer(['hotel' => 'nl', 'publication_observed_at' => self::PUBLICATION, 'pages' => $pages], self::meta(['default' => 'fact'], stale: $stale));
    }

    /**
     * A synthetic three-level tree, every leaf `children: []` (recursive, never capped).
     * No archived index exists today, so the live catalogue serves {@see pagesUnindexed()}.
     */
    public static function pagesDeep(): Response
    {
        $leaf = static fn(array $p): array => $p + ['children' => []];
        $rows = self::pageRows();
        $deep = ['page_id' => 2019005, 'parent_id' => self::PAGE, 'name' => 'Strandstoelen', 'layout' => 'default_3x3', 'icon' => 31, 'order' => 0, 'offer_count' => 0, 'children' => []];
        $tree = [];
        foreach ($rows as $page) {
            if ($page['parent_id'] === null) {
                $page['children'] = array_map(static fn(array $c): array => $c['page_id'] === self::PAGE ? $c + ['children' => [$deep]] : $leaf($c), array_values(array_filter($rows, static fn(array $p): bool => $p['parent_id'] === $page['page_id'])));
                $tree[] = $page;
            }
        }

        return self::answer(['hotel' => 'nl', 'publication_observed_at' => self::PUBLICATION, 'pages' => $tree], self::meta(['default' => 'fact']));
    }

    /** A publication whose catalogue index was not archived: the `page_index` fields null, flat. */
    public static function pagesUnindexed(bool $stale = false): Response
    {
        $pages = array_map(static fn(array $p): array => ['parent_id' => null, 'name' => null, 'icon' => null, 'order' => null, 'children' => null] + $p, self::pageRows());

        return self::answer(['hotel' => 'nl', 'publication_observed_at' => self::PUBLICATION, 'pages' => $pages], self::meta(['default' => 'fact'], groups: self::unindexedGroup(), stale: $stale));
    }

    /** A page of the publication with its offers ({@see PAGE} by default); a page without offers is `page-has-no-offers`. */
    public static function page(int $id = self::PAGE, bool $indexed = true, bool $stale = false): Response
    {
        $offers = array_values(array_filter(self::offerRows($indexed), static fn(array $o): bool => in_array($id, self::pageIds($o), true)));
        $availability = $offers === [] ? ['state' => 'known_empty', 'reason' => 'page-has-no-offers'] : null;

        return self::answer(['page' => self::pageRow($id, $indexed), 'publication_observed_at' => self::PUBLICATION, 'offers' => $offers], self::meta(['default' => 'fact'], $availability, $indexed ? null : self::unindexedGroup(), $stale));
    }

    /** {@see EMPTY_PAGE}: `known_empty` `page-has-no-offers`. */
    public static function pageNoOffers(bool $indexed = true): Response
    {
        return self::page(self::EMPTY_PAGE, $indexed);
    }

    /** An id that is not in the latest publication ({@see RENUMBERED_PAGE}): 404. */
    public static function pageRenumbered(): Response
    {
        return MockResponse::problem(404, 'not-found', 'No page '.self::RENUMBERED_PAGE.' in the latest catalogue publication; page ids are renumbered when the catalogue is republished.');
    }

    // --- offers --------------------------------------------------------------------------------

    /**
     * Offers as the server filters and sorts them (`sort` page, credits, -credits, name); at most
     * {@see OFFERS_PER_PAGE} per page, the next behind `next_cursor`. Nothing left is `no-offers-match`.
     *
     * @param array<string, string> $query the request's query, as sent
     */
    public static function offers(array $query = [], bool $indexed = true, bool $stale = false): Response
    {
        $rows = array_values(array_filter(self::offerRows($indexed, otherPoints: ($query['currency'] ?? null) === 'other'), static fn(array $o): bool => self::offerMatches($o, $query)));
        $sort = $query['sort'] ?? 'page';
        usort($rows, static fn(array $a, array $b): int => match ($sort) {
            'credits' => [self::at($a, 'price', 'credits'), $a['offer_id']] <=> [self::at($b, 'price', 'credits'), $b['offer_id']],
            '-credits' => [self::at($b, 'price', 'credits'), $a['offer_id']] <=> [self::at($a, 'price', 'credits'), $b['offer_id']],
            'name' => [$a['name'], $a['offer_id']] <=> [$b['name'], $b['offer_id']],
            default => [min([PHP_INT_MAX, ...self::pageIds($a)]), $a['offer_id']] <=> [min([PHP_INT_MAX, ...self::pageIds($b)]), $b['offer_id']],
        });

        return self::paged($rows, $query, 100, ['default' => 'fact'], ['state' => 'known_empty', 'reason' => 'no-offers-match'], $stale);
    }

    /**
     * `currency=other`: an offer priced in a points currency the API does not name (X11). Served
     * only for that filter.
     */
    public static function offersOtherPoints(): Response
    {
        return self::offers(['currency' => 'other']);
    }

    // --- limited -------------------------------------------------------------------------------

    /**
     * The limited offers, sorted as the server sorts them (`-sold_share` by default).
     *
     * @param array<string, string> $query
     */
    public static function limited(array $query = [], bool $indexed = true, bool $stale = false): Response
    {
        $rows = self::limitedRows($indexed);
        $sort = $query['sort'] ?? '-sold_share';
        usort($rows, static fn(array $a, array $b): int => match ($sort) {
            'remaining' => [self::at($a, 'limited', 'remaining'), $a['offer_id']] <=> [self::at($b, 'limited', 'remaining'), $b['offer_id']],
            '-first_seen_at' => [$b['first_seen_at'], $a['offer_id']] <=> [$a['first_seen_at'], $b['offer_id']],
            'credits' => [self::at($a, 'price', 'credits'), $a['offer_id']] <=> [self::at($b, 'price', 'credits'), $b['offer_id']],
            default => [$b['sold_share'], $a['offer_id']] <=> [$a['sold_share'], $b['offer_id']],
        });

        return self::paged($rows, $query, 100, self::LIMITED_PROVENANCE, ['state' => 'known_empty', 'reason' => 'no-limited-offers'], $stale);
    }

    /** No limited offer in the catalogue: `known_empty` `no-limited-offers`. */
    public static function limitedNone(): Response
    {
        return self::paged([], [], 100, self::LIMITED_PROVENANCE, ['state' => 'known_empty', 'reason' => 'no-limited-offers'], false);
    }

    // --- history -------------------------------------------------------------------------------

    /**
     * {@see CHEST}'s intervals (`-first_seen_at` by default; `open=true` keeps the open one); any
     * other classname is `never-in-shop-since-tracking`.
     *
     * @param array<string, string> $query
     */
    public static function history(array $query = ['classname' => self::CHEST], bool $stale = false): Response
    {
        $rows = ($query['classname'] ?? null) === self::CHEST ? self::intervalRows() : [];
        if (($query['open'] ?? null) !== null) {
            $rows = array_values(array_filter($rows, static fn(array $i): bool => $i['open'] === ($query['open'] === 'true')));
        }
        if (($query['sort'] ?? '-first_seen_at') === 'first_seen_at') {
            $rows = array_reverse($rows);
        }

        return self::paged($rows, $query, 50, self::HISTORY_PROVENANCE, ['state' => 'known_empty', 'reason' => 'never-in-shop-since-tracking'], $stale);
    }

    /** An item never in the shop since tracking began: `known_empty`. */
    public static function historyNever(): Response
    {
        return self::history(['classname' => 'fixture_never_sold']);
    }

    /** The history without a classname: 400 `invalid-parameter`, `param: classname`. */
    public static function historyWithoutClassname(): Response
    {
        return MockResponse::problem(400, 'invalid-parameter', 'classname is required.', ['param' => 'classname']);
    }

    // --- state ---------------------------------------------------------------------------------

    /** Any shop route on a hotel other than NL: `not_covered` (`hotel-shop-not-collected`), `data: null`. */
    public static function notCovered(string $hotel = 'com'): Response
    {
        $meta = self::meta(['default' => 'fact'], ['state' => 'not_covered', 'reason' => 'hotel-shop-not-collected']);
        $meta['hotel'] = $hotel;

        return self::answer(null, $meta);
    }

    // --- transports ----------------------------------------------------------------------------

    /**
     * A transport answering every shop route on NL as described in the class description, and
     * {@see notCovered()} on every other hotel. `indexed: false` serves an unindexed publication
     * (pages, page names and offer page names null); `stale: true` marks every NL answer stale
     * (`shop-observation-overdue`). Any other route is a 404.
     */
    public static function transport(bool $indexed = true, bool $stale = false): MockTransport
    {
        return new MockTransport(static function (Request $request) use ($indexed, $stale): Response {
            $path = (string) parse_url($request->url, PHP_URL_PATH);
            $query = MockTransport::queryOf($request);
            if (preg_match('#^/v\d+/hotels/([a-z]+)/shop(/.*)$#', $path, $m) !== 1) {
                return MockResponse::problem(404, 'not-found', "ShopFixtures has no answer for {$path}.");
            }
            if ($m[1] !== 'nl') {
                return self::notCovered($m[1]);
            }

            return match (true) {
                $m[2] === '/pages' => match (true) {
                    ! $indexed => self::pagesUnindexed($stale),
                    ($query['flat'] ?? null) === 'true' => self::pagesFlat($stale),
                    default => self::pages($stale),
                },
                preg_match('#^/pages/(\d+)$#', $m[2], $id) === 1 && in_array((int) $id[1], array_column(self::pageRows(), 'page_id'), true) => self::page((int) $id[1], $indexed, $stale),
                str_starts_with($m[2], '/pages/') => self::pageRenumbered(),
                $m[2] === '/offers' => self::offers($query, $indexed, $stale),
                $m[2] === '/limited' => self::limited($query, $indexed, $stale),
                $m[2] === '/history' => ($query['classname'] ?? '') === '' ? self::historyWithoutClassname() : self::history($query, $stale),
                default => MockResponse::problem(404, 'not-found', "ShopFixtures has no answer for {$path}."),
            };
        });
    }

    /**
     * Every fixture by name, with the operation it answers and whether the pinned contract accepts
     * it. The SDK's contract suite validates the valid ones, and proves any other fails only for the
     * reason it exists.
     *
     * @return array<string, array{operation: string, response: Response, contractValid: bool}>
     */
    public static function all(): array
    {
        $out = [];
        foreach ([
            'pages' => 'shop.pages', 'pagesFlat' => 'shop.pages', 'pagesUnindexed' => 'shop.pages',
            'page' => 'shop.page', 'pageNoOffers' => 'shop.page', 'pageRenumbered' => 'shop.page',
            'offers' => 'shop.offers', 'limited' => 'shop.limited', 'limitedNone' => 'shop.limited',
            'history' => 'shop.history', 'historyNever' => 'shop.history', 'historyWithoutClassname' => 'shop.history', 'notCovered' => 'shop.offers',
        ] as $name => $operation) {
            $out[$name] = ['operation' => $operation, 'response' => self::$name(), 'contractValid' => true];
        }

        return $out + [
            'pagesStale' => ['operation' => 'shop.pages', 'response' => self::pages(stale: true), 'contractValid' => true],
            'pageUnindexed' => ['operation' => 'shop.page', 'response' => self::page(indexed: false), 'contractValid' => true],
            'pageLimited' => ['operation' => 'shop.page', 'response' => self::page(2019120), 'contractValid' => true],
            'offersPage2' => ['operation' => 'shop.offers', 'response' => self::offers(['cursor' => 'o'.self::OFFERS_PER_PAGE]), 'contractValid' => true],
            'offersUnindexed' => ['operation' => 'shop.offers', 'response' => self::offers(indexed: false), 'contractValid' => true],
            'offersNoMatch' => ['operation' => 'shop.offers', 'response' => self::offers(['classname' => 'fixture_never_sold']), 'contractValid' => true],
            'historyStale' => ['operation' => 'shop.history', 'response' => self::history(stale: true), 'contractValid' => true],
            'offersOtherPoints' => ['operation' => 'shop.offers', 'response' => self::offersOtherPoints(), 'contractValid' => true],
            'pagesDeep' => ['operation' => 'shop.pages', 'response' => self::pagesDeep(), 'contractValid' => true],
        ];
    }

    // --- building blocks -----------------------------------------------------------------------

    /** @return list<array<string, mixed>> the publication's pages, flat, in tree order */
    private static function pageRows(): array
    {
        $p = static fn(int $id, ?int $parent, string $name, string $layout, int $icon, int $order, int $offers): array => ['page_id' => $id, 'parent_id' => $parent, 'name' => $name, 'layout' => $layout, 'icon' => $icon, 'order' => $order, 'offer_count' => $offers];

        return [
            $p(2018990, null, 'Uitgelicht', 'frontpage4', 1, 0, 0),
            $p(2019120, 2018990, 'Draken LTD', 'default_3x3', 77, 0, 4),
            $p(2018996, null, 'Zomer', 'default_3x3', 31, 1, 0),
            $p(self::PAGE, 2018996, 'Strandkist', 'default_3x3', 31, 0, 3),
            $p(self::EMPTY_PAGE, 2018996, 'Binnenkort', 'default_3x3', 31, 1, 0),
            $p(2019200, null, 'Huisdieren & bots', 'pets', 54, 2, 2),
            $p(2019300, null, 'Effecten', 'default_3x3', 60, 3, 1),
        ];
    }

    /** @return array<string, mixed> one page, without children */
    private static function pageRow(int $id, bool $indexed): array
    {
        $page = array_values(array_filter(self::pageRows(), static fn(array $p): bool => $p['page_id'] === $id))[0];

        return $indexed ? $page : ['parent_id' => null, 'name' => null, 'icon' => null, 'order' => null] + $page;
    }

    /** @return list<array<string, mixed>> every offer of the publication (the `other`-points one only with `$otherPoints`) */
    private static function offerRows(bool $indexed, bool $otherPoints = false): array
    {
        $ref = static fn(int ...$ids): array => array_map(static fn(int $id): array => ['page_id' => $id, 'name' => $indexed ? self::pageRow($id, true)['name'] : null], $ids);
        $furni = static fn(string $id, string $name, int $amount = 1): array => ['furni' => ['kind' => 'furni', 'id' => $id, 'name' => $name], 'amount' => $amount, 'kind' => 'furni'];
        $none = static fn(string $kind): array => ['furni' => null, 'amount' => 1, 'kind' => $kind];
        $price = static fn(int $credits, int $points = 0, ?string $type = null): array => ['credits' => $credits, 'points' => $points, 'point_type' => $type];
        $offer = static fn(int $id, array $pages, string $name, array $price, int $club, ?bool $gift, array $products, ?array $limited = null): array => [
            'offer_id' => $id, 'pages' => $pages, 'name' => $name, 'price' => $price, 'club_level' => $club, 'is_limited' => $limited !== null, 'limited' => $limited, 'can_gift' => $gift, 'products' => $products];

        return [
            $offer(77120, $ref(self::PAGE, 2019120), 'Strandkist', $price(12), 0, true, [$furni(self::CHEST, 'Strandkist')]),
            $offer(77125, $ref(self::PAGE), 'Strandpakket', $price(25, 10, 'duckets'), 0, false, [
                $furni(self::CHEST, 'Strandkist', 2), ['furni' => ['kind' => 'badge', 'id' => 'NLFX1', 'name' => 'Strandganger'], 'amount' => 1, 'kind' => 'badge'], $none('effect'),
            ]),
            ...($otherPoints ? [$offer(77130, $ref(2019300), 'Zomergloed', $price(5, 30, 'other'), 0, null, [$none('other')])] : []),
            $offer(77135, $ref(self::PAGE), 'Welkomstschelp', $price(0), 0, true, [$furni('fixture_welcome_shell', 'Welkomstschelp')]),
            $offer(77140, $ref(2019200), 'Robotvriend', $price(0, 15, 'diamonds'), 1, null, [$none('bot')]),
            $offer(77141, $ref(2019200), 'Puppy', $price(20), 0, false, [$none('pet')]),
            $offer(77150, $ref(2019300), 'Vuurvliegjes', $price(3, 5, 'duckets'), 1, true, [$none('effect')]),
            ...array_map(static fn(array $l): array => array_diff_key($l, ['sold_share' => true, 'first_seen_at' => true]), self::limitedRows($indexed)),
        ];
    }

    /** @return list<array<string, mixed>> the limited offers, with their limited fields */
    private static function limitedRows(bool $indexed): array
    {
        $pages = [['page_id' => 2019120, 'name' => $indexed ? 'Draken LTD' : null]];
        $ltd = static fn(int $id, string $classname, string $name, int $credits, int $diamonds, int $total, int $remaining, string $firstSeen): array => [
            'offer_id' => $id, 'pages' => $pages, 'name' => $name, 'price' => ['credits' => $credits, 'points' => $diamonds, 'point_type' => 'diamonds'], 'club_level' => 0, 'is_limited' => true,
            'limited' => ['total' => $total, 'remaining' => $remaining], 'can_gift' => false,
            'products' => [['furni' => ['kind' => 'furni', 'id' => $classname, 'name' => $name], 'amount' => 1, 'kind' => 'furni']],
            'sold_share' => round(1 - $remaining / $total, 3), 'first_seen_at' => $firstSeen];

        return [
            $ltd(77301, self::DRAGON, 'Gouden Draak', 25, 25, 500, 137, '2026-09-14T12:02:41Z'),
            $ltd(77302, 'fixture_ltd_silverdragon', 'Zilveren Draak', 20, 20, 250, 0, '2026-09-08T12:01:10Z'),
            $ltd(77303, 'fixture_ltd_jadedragon', 'Jade Draak', 30, 30, 1000, 3, '2026-09-16T18:00:00Z'),
        ];
    }

    /** @return list<array<string, mixed>> {@see CHEST}'s presence intervals, newest first */
    private static function intervalRows(): array
    {
        $interval = static fn(int $credits, string $first, string $last, bool $open, ?string $earliest): array => [
            'furni' => ['kind' => 'furni', 'id' => self::CHEST, 'name' => 'Strandkist'], 'amount' => 2, 'offer_id' => 77120, 'pages' => [['page_id' => self::PAGE, 'name' => 'Strandkist']],
            'price' => ['credits' => $credits, 'points' => 0, 'point_type' => null], 'first_seen_at' => $first, 'last_seen_at' => $last, 'open' => $open,
            'timing' => ['detected_at' => $first, 'occurred_at' => null, 'basis' => 'scrape_diff', 'earliest' => $earliest, 'latest' => $first]];

        return [
            $interval(12, '2026-09-01T06:02:55Z', self::PUBLICATION, true, '2026-09-01T00:03:01Z'),
            $interval(10, '2026-08-10T12:01:40Z', '2026-09-01T00:03:01Z', false, '2026-08-10T06:02:12Z'),
            $interval(8, '2026-05-20T00:04:10Z', '2026-06-30T18:03:22Z', false, '2026-05-06T12:00:30Z'),
        ];
    }

    /**
     * @param array<string, mixed>  $offer
     * @param array<string, string> $query
     */
    private static function offerMatches(array $offer, array $query): bool
    {
        $products = is_array($offer['products']) ? $offer['products'] : [];
        $items = array_map(static fn(mixed $p): mixed => self::at(is_array($p) ? $p : [], 'furni', 'id'), $products);

        return match (true) {
            isset($query['classname']) && ! in_array($query['classname'], $items, true) => false,
            isset($query['currency']) && ($query['currency'] === 'credits' ? self::at($offer, 'price', 'points') !== 0 : self::at($offer, 'price', 'point_type') !== $query['currency']) => false,
            isset($query['club']) && $offer['club_level'] > (int) $query['club'] => false,
            isset($query['limited']) && $offer['is_limited'] !== ($query['limited'] === 'true') => false,
            isset($query['page_id']) && ! in_array((int) $query['page_id'], self::pageIds($offer), true) => false,
            default => true,
        };
    }

    /**
     * A nested value of a fixture row, or null.
     *
     * @param array<array-key, mixed> $row
     */
    private static function at(array $row, string ...$keys): mixed
    {
        $value = $row;
        foreach ($keys as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }

    /**
     * The page ids an offer row is listed on.
     *
     * @param array<array-key, mixed> $offer
     *
     * @return list<mixed>
     */
    private static function pageIds(array $offer): array
    {
        return is_array($offer['pages'] ?? null) ? array_values(array_column($offer['pages'], 'page_id')) : [];
    }

    /** @return array<string, array<string, string>> */
    private static function unindexedGroup(): array
    {
        return ['page_index' => ['state' => 'not_collected', 'reason' => 'catalog-index-not-archived']];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string>      $query
     * @param array<string, mixed>       $provenance
     * @param array<string, mixed>       $empty      the availability of an empty answer
     */
    private static function paged(array $rows, array $query, int $default, array $provenance, array $empty, bool $stale): Response
    {
        $limit = (int) ($query['limit'] ?? $default);
        $offset = (int) ltrim($query['cursor'] ?? 'o0', 'o');
        $size = min($limit, self::OFFERS_PER_PAGE);
        $slice = array_slice($rows, $offset, $size);
        $next = $offset + $size < count($rows) ? 'o'.($offset + $size) : null;
        $meta = self::meta($provenance, $rows === [] ? $empty : null, stale: $stale);
        $meta['page'] = ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $next];

        return self::answer($slice, $meta);
    }

    /**
     * @param array<string, mixed>                       $provenance
     * @param array<string, mixed>|null                  $availability null: available (or stale with `$stale`)
     * @param array<string, array<string, string>>|null $groups
     *
     * @return array<string, mixed>
     */
    private static function meta(array $provenance, ?array $availability = null, ?array $groups = null, bool $stale = false): array
    {
        $availability ??= $stale ? ['state' => 'stale', 'reason' => 'shop-observation-overdue'] : ['state' => 'available'];
        if ($groups !== null) {
            $availability['groups'] = $groups;
        }
        $asOf = $stale ? '2026-09-16T12:01:44Z' : self::PUBLICATION;

        return ['generated_at' => '2026-09-17T10:11:43Z', 'hotel' => 'nl',
            'freshness' => ['as_of' => $asOf, 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 21600, 'next_expected_at' => $stale ? null : '2026-09-17T12:03:10Z', 'age_s' => $stale ? 79799 : 14913],
            'provenance' => $provenance, 'availability' => $availability, 'coverage' => self::COVERAGE];
    }

    /** @param array<string, mixed> $meta */
    private static function answer(mixed $data, array $meta): Response
    {
        $body = ['data' => $data, 'meta' => $meta];

        return MockResponse::json(200, $body, ['X-RateLimit-Cost' => '1', 'Cache-Control' => self::BATCH, 'ETag' => 'W/"c-'.md5((string) json_encode($body)).'"']);
    }
}
