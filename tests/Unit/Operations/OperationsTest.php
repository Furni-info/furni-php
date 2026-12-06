<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Operations;

use Furni\Operations\HotelParam;
use Furni\Operations\Operation;
use Furni\Operations\Operations;
use Furni\Operations\ParamType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OperationsTest extends TestCase
{
    public function test_the_frozen_surface_is_exactly_102_operations(): void
    {
        $bySlice = ['F0' => 0, 'F1' => 0, 'F2' => 0, 'F3' => 0, 'F4' => 0, 'F5' => 0, 'F6' => 0, 'F7' => 0, 'F8' => 0, 'F9' => 0];
        foreach (Operations::all() as $operation) {
            $bySlice[$operation->slice]++;
        }

        self::assertCount(102, Operations::all());
        self::assertSame(['F0' => 5, 'F1' => 33, 'F2' => 10, 'F3' => 18, 'F4' => 13, 'F5' => 3, 'F6' => 3, 'F7' => 8, 'F8' => 4, 'F9' => 5], $bySlice);
    }

    public function test_the_keyless_set_is_closed(): void
    {
        $keyless = array_keys(array_filter(Operations::all(), static fn(Operation $o): bool => ! $o->keyed));
        sort($keyless);

        // health, changelog, coverage, the figure utilities and the room decor catalogue.
        self::assertSame(['figures.decode', 'figures.encode', 'meta.changelog', 'meta.coverage', 'meta.health', 'render.room.decor'], $keyless);
        self::assertTrue(Operations::get('meta.quota')->keyed, '/meta/quota is keyed (cost 0)');
    }

    public function test_only_quota_is_private_no_store(): void
    {
        $noStore = array_keys(array_filter(Operations::all(), static fn(Operation $o): bool => $o->noStore));

        self::assertSame(['meta.quota'], $noStore);
    }

    public function test_paths_are_unique(): void
    {
        $paths = array_map(static fn(Operation $o): string => $o->path, Operations::all());

        self::assertSame(count($paths), count(array_unique($paths)));
    }

    public function test_paginated_operations_take_limit_cursor_and_sort(): void
    {
        $paginated = array_filter(Operations::all(), static fn(Operation $o): bool => $o->paginated);

        self::assertCount(55, $paginated);
        foreach ($paginated as $operation) {
            self::assertSame(ParamType::Limit, $operation->param('limit')?->type, $operation->id);
            self::assertSame(ParamType::Cursor, $operation->param('cursor')?->type, $operation->id);
            // The rating and presence series, the streams and the market logs, the leaderboards
            // (by rank), the figure sets (by type, then set id), the movers (by the size of the move) and the popular-clothing list (by its
            // `metric`) have one order and no sort parameter; the two firehose lists (the hotel's
            // activity and market events) take the `-detected_at`/`detected_at` direction only.
            $sorted = in_array($operation->id, ['activity.feed', 'market.events'], true);
            self::assertSame(! $sorted && (in_array($operation->id, ['rooms.ratings', 'presence.history', 'insights.leaderboards', 'clothing.popular', 'insights.trending', 'insights.volume', 'figures.sets'], true) || in_array($operation->slice, ['F4', 'F8'], true)) ? null : ParamType::Sort, $operation->param('sort')?->type, $operation->id);
        }
        self::assertSame(
            ['furni.bundles' => 'bundles', 'furni.line' => 'items', 'furni.market.history' => 'points', 'furni.market.offers' => 'offers', 'furni.market.serials' => 'sightings', 'furni.revisions' => 'revisions', 'recipes.table' => 'recipes', 'insights.leaderboards' => 'entries', 'users.achievements' => 'achievements'],
            array_filter(array_map(static fn(Operation $o): ?string => $o->pagedField, Operations::all())) + [],
        );
    }

    public function test_bounded_lists_reject_paging_parameters(): void
    {
        foreach (['meta.coverage', 'hotels.index', 'furni.categories', 'clothing.parts'] as $id) {
            $operation = Operations::get($id);
            self::assertTrue($operation->list, $id);
            self::assertFalse($operation->paginated, $id);
            self::assertNull($operation->param('cursor'), $id);
            self::assertNull($operation->param('limit'), $id);
        }
        self::assertSame(25, Operations::get('furni.search')->param('limit')?->max, 'search is bounded at 25');
    }

    public function test_hotel_semantics_agree_with_the_declared_parameters(): void
    {
        foreach (Operations::all() as $operation) {
            $param = $operation->param('hotel');
            if ($operation->hotel === HotelParam::None) {
                self::assertNull($param, "{$operation->id} is hotel-independent and must not declare hotel");
            } else {
                self::assertNotNull($param, "{$operation->id} must declare hotel");
                self::assertSame($operation->hotel === HotelParam::Required, $param->required, $operation->id);
            }
        }
        self::assertSame(HotelParam::None, Operations::get('furni.names')->hotel, 'names returns every hotel');
        self::assertSame(HotelParam::Required, Operations::get('furni.resolve')->hotel);
    }

    public function test_the_unsupported_observed_drops_sort_is_not_offered(): void
    {
        $sort = Operations::get('crackables.index')->param('sort');
        self::assertNotNull($sort);
        self::assertNotContains('-observed_drops', $sort->allowed);
    }

    public function test_concrete_paths_match_their_operation_and_static_segments_win(): void
    {
        $cases = [
            '/furni/search' => 'furni.search',
            '/furni/resolve' => 'furni.resolve',
            '/furni/categories' => 'furni.categories',
            '/furni/lines' => 'furni.lines',
            '/furni/lines/UA' => 'furni.line',
            '/furni/throne' => 'furni.show',
            '/furni/rare_dragonlamp%2A3' => 'furni.show',
            '/furni/throne/revisions/61856' => 'furni.revision',
            '/recipes/tables' => 'recipes.tables',
            '/recipes/tables/bazaar_c17_colourbucket' => 'recipes.table',
            '/recipes/bazaar_c17_curtainblue' => 'recipes.show',
            '/figures/encode' => 'figures.encode',
            '/figures/hr-3871-45.hd-180-1' => 'figures.decode',
            '/clothing/parts' => 'clothing.parts',
            '/meta/health' => 'meta.health',
            '/hotels/nl/market/prices' => 'market.prices',
            '/hotels/nl/market/offers' => 'market.offers',
            '/hotels/nl/market/ltd' => 'market.ltd',
            '/furni/throne/market' => 'furni.market',
            '/furni/throne/market/offers' => 'furni.market.offers',
            '/furni/throne/market/serials' => 'furni.market.serials',
        ];
        foreach ($cases as $path => $expected) {
            self::assertSame($expected, Operations::matchPath($path)?->id, $path);
        }
        self::assertSame('market.stats', Operations::matchPath('/hotels/nl/market/stats')?->id);
        self::assertSame('furni.visual', Operations::matchPath('/furni/throne/visual')?->id);
    }

    public function test_unknown_operation_ids_fail(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Operations::get('market.nosuchthing');
    }

    public function test_path_parameters_are_listed_in_order(): void
    {
        self::assertSame(['cn', 'rev'], Operations::get('furni.revision')->pathParams());
        self::assertSame([], Operations::get('furni.index')->pathParams());
        self::assertSame(['hotel'], Operations::get('market.prices')->pathParams(), 'the hotel-native market takes the hotel as its path');
    }
}
