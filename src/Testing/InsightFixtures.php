<?php

declare(strict_types=1);

namespace Furni\Testing;

use Furni\Http\Request;
use Furni\Http\Response;

/**
 * Answers for the Historical Insights routes (`market()->stats()`, `deals()`, `trending()`,
 * `volume()`) for a `MockTransport`. The hotel in the path picks the case:
 *
 * | hotel | stats | boards |
 * |---|---|---|
 * | `nl` | complete, `open_offers` set, `acquired_items` with `of` and `share` | available and complete, the same population |
 * | `fr` | `complete: false` (`history-acquisition-unverified`), `open_offers` null, `meta.credits` set, population without `of`/`share` | the same incomplete state, population without `of`/`share` |
 * | `it` | the four sums (`trades_*`, `credit_volume_*`) null: no row for those days; `complete: false` (`history-acquisition-unverified`) | |
 * | `de` | `stale` (`stats-not-refreshed`) | `known_empty`: `no-deals-match`, `no-trending-items`, `no-volume-in-window` |
 * | `es` | | `stale` (`insight-not-refreshed`; volume: `buckets-not-closed`) with rows |
 *
 * Deals on NL span all three confidences (the server's default `min_confidence=medium` drops the low
 * one), honour `min_discount`, `min_confidence`, `min_price`, `max_price` and `sort`, and page two
 * at a time. Trending and volume honour `min_velocity` and `window`/`by`. Invented items only.
 *
 * ```php
 * $client = Furni::client('test-key', transport: new MockTransport(InsightFixtures::answer(...)));
 * $client->hotel(Hotel::NL)->market()->deals()->page();
 * ```
 */
final class InsightFixtures
{
    public const PER_PAGE = 2;

    public const CREDIT = 'Collected by QDave, habboapi.site';

    private const DEALS = [
        ['rare_fixture_dragonlamp', 'Drakenlamp', 2900, 4100, 11, 19, 3, 'high'],
        ['fixture_gold_throne', 'Gouden Troon', 4200, 5600, 8, 12, 2, 'medium'],
        ['fixture_ruby_chair', 'Robijnstoel', 700, 1000, 6, 9, 5, 'medium'],
        ['fixture_pearl_sofa', 'Parelbank', 2400, 3000, 12, 31, 1, 'high'],
        ['fixture_odd_lamp', 'Rare Lamp', 150, 300, 3, 3, 1, 'low'],
    ];

    private const TRENDING = [
        ['fixture_pumpkin_chair', 'Pompoenstoel', 14.0, 3.5, 4.0, 120],
        ['fixture_snow_globe', 'Sneeuwbol', 9.33, 4.67, 2.0, 340],
        ['fixture_ice_throne', 'IJstroon', 2.0, 1.6, 1.25, null],
    ];

    private const VOLUME = [
        ['fixture_gold_throne', 'Gouden Troon', 140, 588000, 0.1842],
        ['fixture_pearl_sofa', 'Parelbank', 95, 228000, 0.0714],
        ['fixture_ruby_chair', 'Robijnstoel', 410, 287000, 0.0899],
        ['fixture_pumpkin_chair', 'Pompoenstoel', 600, 72000, 0.0225],
    ];

    /** The router for a `MockTransport` handler: stats, deals, trending and volume; any other path is a 404. */
    public static function answer(Request $request): Response
    {
        $path = (string) preg_replace('#^/v\d+#', '', (string) parse_url($request->url, PHP_URL_PATH));
        $query = MockTransport::queryOf($request);

        return match (true) {
            preg_match('#^/hotels/([a-z]+)/market/stats$#', $path, $m) === 1 => self::stats($m[1]),
            preg_match('#^/hotels/([a-z]+)/insights/deals$#', $path, $m) === 1 => self::deals($m[1], $query),
            preg_match('#^/hotels/([a-z]+)/insights/trending$#', $path, $m) === 1 => self::trending($m[1], $query),
            preg_match('#^/hotels/([a-z]+)/insights/volume$#', $path, $m) === 1 => self::volume($m[1], $query),
            default => MockResponse::problem(404, 'not-found', "InsightFixtures has no answer for {$path}."),
        };
    }

    /** The hotel's headline numbers: see the class table for the case per hotel. */
    public static function stats(string $hotel = 'nl'): Response
    {
        $data = ['hotel' => $hotel, 'trades_24h' => 81402, 'trades_7d' => 574390, 'credit_volume_24h' => 3120544, 'credit_volume_7d' => 22190871,
            'priced_items' => 13588, 'open_entries' => 4212, 'open_offers' => $hotel === 'nl' ? 9876 : null, 'active_items_24h' => 4120, 'computed_at' => '2026-09-17T10:10:00Z'];
        if ($hotel === 'it') {
            // No row for the boundary day or for any of the seven: the sums are null, never 0.
            $data = array_merge($data, ['trades_24h' => null, 'trades_7d' => null, 'credit_volume_24h' => null, 'credit_volume_7d' => null]);
        }
        $availability = match ($hotel) {
            'fr', 'it' => ['state' => 'available', 'complete' => false, 'reason' => 'history-acquisition-unverified'],
            'de' => ['state' => 'stale', 'reason' => 'stats-not-refreshed'],
            default => ['state' => 'available'],
        };
        $meta = self::meta($hotel, $availability, 'market-stats', 300, 'near_realtime');

        return MockResponse::envelope($data, $meta, ['Cache-Control' => 'private, max-age=300']);
    }

    /**
     * @param array<string, string> $query
     */
    public static function deals(string $hotel = 'nl', array $query = []): Response
    {
        $minDiscount = (float) ($query['min_discount'] ?? 0.2);
        $rank = ['low' => 0, 'medium' => 1, 'high' => 2];
        $minConfidence = $rank[$query['min_confidence'] ?? 'medium'] ?? 1;
        $rows = [];
        foreach (self::DEALS as [$id, $name, $current, $reference, $days, $count, $offers, $confidence]) {
            $discount = round(1 - $current / $reference, 3);
            if ($discount < $minDiscount || $rank[$confidence] < $minConfidence || $current < (int) ($query['min_price'] ?? 0) || $current > (int) ($query['max_price'] ?? PHP_INT_MAX)) {
                continue;
            }
            $rows[] = ['furni' => ['kind' => 'furni', 'id' => $id, 'name' => $name], 'hotel' => $hotel, 'current_price' => $current, 'reference_price' => $reference, 'discount' => $discount,
                'sold_days_30d' => $days, 'sold_count_30d' => $count, 'open_offers' => $offers, 'confidence' => $confidence,
                'freshness' => ['as_of' => '2026-09-17T10:10:02Z', 'as_of_kind' => 'observed', 'cadence_class' => 'near_realtime', 'cadence_s' => 300, 'next_expected_at' => '2026-09-17T10:15:02Z', 'age_s' => 101],
                'computed_at' => '2026-09-17T10:10:30Z'];
        }
        $sort = $query['sort'] ?? '-discount';
        usort($rows, static fn(array $a, array $b): int => match ($sort) {
            'current_price' => [$a['current_price'], $a['furni']['id']] <=> [$b['current_price'], $b['furni']['id']],
            '-sold_count_30d' => [$b['sold_count_30d'], $a['furni']['id']] <=> [$a['sold_count_30d'], $b['furni']['id']],
            default => [$b['discount'], $a['furni']['id']] <=> [$a['discount'], $b['furni']['id']],
        });

        return self::board($hotel, $rows, $query, 'deals', 300, 'near_realtime', 'no-deals-match', 'insight-not-refreshed');
    }

    /**
     * @param array<string, string> $query
     */
    public static function trending(string $hotel = 'nl', array $query = []): Response
    {
        $min = (float) ($query['min_velocity'] ?? 1.0);
        $rows = [];
        foreach (self::TRENDING as [$id, $name, $velocity, $baseline, $acceleration, $price]) {
            if ($velocity >= $min) {
                $rows[] = ['furni' => ['kind' => 'furni', 'id' => $id, 'name' => $name], 'hotel' => $hotel, 'velocity' => $velocity, 'baseline_velocity' => $baseline, 'acceleration' => $acceleration, 'current_price' => $price, 'computed_at' => '2026-09-17T10:00:00Z'];
            }
        }
        usort($rows, static fn(array $a, array $b): int => [$b['acceleration'], $a['furni']['id']] <=> [$a['acceleration'], $b['furni']['id']]);

        return self::board($hotel, $rows, $query, 'trending', 900, 'warm', 'no-trending-items', 'insight-not-refreshed');
    }

    /**
     * @param array<string, string> $query
     */
    public static function volume(string $hotel = 'nl', array $query = []): Response
    {
        $window = $query['window'] ?? '7d';
        $by = $query['by'] ?? 'credits';
        $rows = [];
        foreach (self::VOLUME as [$id, $name, $count, $credits, $share]) {
            $rows[] = ['furni' => ['kind' => 'furni', 'id' => $id, 'name' => $name], 'hotel' => $hotel, 'window' => $window, 'sold_count' => $count, 'credit_volume' => $credits, 'share_of_hotel_volume' => $share];
        }
        $key = $by === 'sales' ? 'sold_count' : 'credit_volume';
        usort($rows, static fn(array $a, array $b): int => [$b[$key], $a['furni']['id']] <=> [$a[$key], $b['furni']['id']]);

        return self::board($hotel, $rows, $query, 'volume', 86400, 'batch', 'no-volume-in-window', 'buckets-not-closed');
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string>      $query
     */
    private static function board(string $hotel, array $rows, array $query, string $method, int $cadence, string $class, string $emptyReason, string $staleReason): Response
    {
        $empty = $hotel === 'de';
        $rows = $empty ? [] : $rows;
        $availability = match (true) {
            $empty => ['state' => 'known_empty', 'reason' => $emptyReason],
            $hotel === 'es' => ['state' => 'stale', 'reason' => $staleReason],
            $hotel === 'fr' => ['state' => 'available', 'complete' => false, 'reason' => 'history-acquisition-unverified'],
            $rows === [] => ['state' => 'known_empty', 'reason' => $emptyReason],
            default => ['state' => 'available'],
        };
        $limit = (int) ($query['limit'] ?? self::PER_PAGE);
        $offset = (int) ltrim($query['cursor'] ?? 'o0', 'o');
        $slice = array_slice($rows, $offset, $limit);
        $meta = self::meta($hotel, $availability, $method, $cadence, $class) + ['page' => ['count' => count($slice), 'limit' => $limit, 'next_cursor' => $offset + $limit < count($rows) ? 'o'.($offset + $limit) : null]];

        return MockResponse::envelope($slice, $meta, ['Cache-Control' => 'private, max-age=300']);
    }

    /**
     * @param array<string, mixed> $availability
     *
     * @return array<string, mixed>
     */
    private static function meta(string $hotel, array $availability, string $method, int $cadence, string $class): array
    {
        $population = ['scope' => 'acquired_items', 'size' => 13569, 'as_of' => '2026-09-17T08:00:00Z', 'note' => '31 eligible items not reported by Habbo; 0 not yet checked; the market-active population is not stated.'];
        if ($hotel === 'nl' || $hotel === 'es') {
            $population += ['of' => 13600, 'share' => 0.9977];
        }

        return MockResponse::meta([
            'generated_at' => '2026-09-17T10:11:43Z', 'hotel' => $hotel,
            'freshness' => ['as_of' => '2026-09-17T10:10:30Z', 'as_of_kind' => 'computed', 'cadence_class' => $class, 'cadence_s' => $cadence, 'next_expected_at' => '2026-09-17T10:15:30Z', 'age_s' => 73],
            'provenance' => ['default' => 'derived'], 'availability' => $availability, 'population' => $population,
            'method' => ['name' => $method, 'version' => '2026.09', 'url' => "https://furni.info/docs/methods/{$method}"],
            'credits' => $hotel === 'fr' ? [self::CREDIT] : [],
        ]);
    }
}
