<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Shop;

use Furni\Data\Shop\ShopLimited;
use Furni\Data\Shop\ShopPresenceInterval;
use Furni\Enums\PointType;
use Furni\Enums\ProductKind;
use Furni\Enums\RefKind;
use Furni\Furni;
use Furni\Hotel;
use Furni\Hydration\Reader;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** The shop models, hydrated from schema 05 shapes (invented values). */
final class ShopModelsTest extends TestCase
{
    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private static function offer(array $over = []): array
    {
        return $over + ['offer_id' => 77120, 'pages' => [['page_id' => 2019004, 'name' => 'Strandkist'], ['page_id' => 2019311, 'name' => null]], 'name' => 'Strandkist',
            'price' => ['credits' => 3, 'points' => 0, 'point_type' => null], 'club_level' => 0, 'is_limited' => false, 'limited' => null, 'can_gift' => null,
            'products' => [['furni' => ['kind' => 'furni', 'id' => 'seaside_c26_chestb', 'name' => 'Strandkist'], 'amount' => 1, 'kind' => 'furni']]];
    }

    /**
     * A shop answering one envelope with `$data`, through the SDK's real query path.
     *
     * @param array<string, mixed> $data
     */
    private static function shop(array $data): \Furni\Resources\ShopResource
    {
        $meta = ['generated_at' => '2026-09-17T10:00:00Z', 'hotel' => 'nl', 'provenance' => ['default' => 'fact'], 'availability' => ['state' => 'available'],
            'freshness' => ['as_of' => '2026-09-17T06:00:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 21600, 'next_expected_at' => null, 'age_s' => 14400]];

        return Furni::client('k', transport: (new MockTransport())->push(MockResponse::json(200, ['data' => $data, 'meta' => $meta])))->hotel(Hotel::NL)->shop();
    }

    public function test_the_tree_nests_and_an_unindexed_publication_keeps_its_nulls(): void
    {
        $tree = self::shop(['hotel' => 'nl', 'publication_observed_at' => '2026-09-17T06:00:00Z', 'pages' => [
            ['page_id' => 1, 'parent_id' => null, 'name' => 'Meubels', 'layout' => 'default_3x3', 'icon' => 12, 'order' => 0, 'offer_count' => 0, 'children' => [
                ['page_id' => 2019004, 'parent_id' => 1, 'name' => 'Strandkist', 'layout' => 'default_3x3', 'icon' => 40, 'order' => 3, 'offer_count' => 14, 'children' => []],
            ]],
            ['page_id' => 2019311, 'parent_id' => null, 'name' => null, 'layout' => 'default_3x3', 'icon' => null, 'order' => null, 'offer_count' => 6, 'children' => null],
        ]])->pages()->get();

        self::assertSame([Hotel::NL, '2026-09-17T06:00:00+00:00'], [$tree->hotel, $tree->publicationObservedAt->format(DATE_ATOM)]);
        [$root, $unindexed] = $tree->pages;
        self::assertNotNull($root->children);
        $leaf = $root->children[0];
        self::assertSame([2019004, 1, 14], [$leaf->pageId, $leaf->parentId, $leaf->offerCount]);
        self::assertSame([], $leaf->children, 'an indexed leaf has no children: [], known; null means the index is missing');
        self::assertTrue($root->isIndexed());
        self::assertSame([false, null, null, null], [$unindexed->isIndexed(), $unindexed->name, $unindexed->order, $unindexed->children]);
    }

    public function test_an_offer_on_two_pages_a_bundle_and_products_without_an_item(): void
    {
        $detail = self::shop(['page' => ['page_id' => 2019004, 'parent_id' => 1, 'name' => 'Strandkist', 'layout' => 'default_3x3', 'icon' => 40, 'order' => 3, 'offer_count' => 2],
            'publication_observed_at' => '2026-09-17T06:00:00Z', 'offers' => [
                self::offer(),
                self::offer(['offer_id' => 77125, 'name' => 'Strandpakket', 'price' => ['credits' => 25, 'points' => 10, 'point_type' => 'other'], 'can_gift' => true, 'products' => [
                    ['furni' => ['kind' => 'furni', 'id' => 'seaside_c26_chestb', 'name' => 'Strandkist'], 'amount' => 2, 'kind' => 'furni'],
                    ['furni' => ['kind' => 'badge', 'id' => 'NLS26', 'name' => 'Zomer 2026'], 'amount' => 1, 'kind' => 'badge'],
                    ['furni' => null, 'amount' => 1, 'kind' => 'bot'],
                ]]),
            ]])->page(2019004)->get();

        [$single, $bundle] = $detail->offers;
        self::assertSame([[2019004, 2019311], null, null], [array_map(static fn($p): int => $p->pageId, $single->pages), $single->pages[1]->name, $single->price->pointType]);
        self::assertSame([false, null], [$single->isBundle(), $single->canGift]);
        self::assertTrue($bundle->isBundle());
        self::assertSame(PointType::Other, $bundle->price->pointType, 'X11: a points currency the API does not name');
        self::assertSame([RefKind::Badge, ProductKind::Bot, null], [$bundle->products[1]->item?->kind, $bundle->products[2]->kind, $bundle->products[2]->item]);
    }

    public function test_a_limited_offer_composes_the_offer(): void
    {
        $limited = ShopLimited::fromReader(Reader::of(self::offer(['offer_id' => 77301, 'name' => 'Gouden Draak', 'is_limited' => true, 'limited' => ['total' => 1500, 'remaining' => 300],
            'price' => ['credits' => 25, 'points' => 25, 'point_type' => 'diamonds']]) + ['sold_share' => 0.8, 'first_seen_at' => '2026-09-15T06:00:00Z']));

        self::assertSame(['Gouden Draak', 1500, 300, PointType::Diamonds], [$limited->offer->name, $limited->offer->limited?->total, $limited->offer->limited?->remaining, $limited->offer->price->pointType]);
        self::assertSame([0.8, '2026-09-15'], [$limited->soldShare, $limited->firstSeenAt->format('Y-m-d')]);
    }

    public function test_a_presence_interval(): void
    {
        $interval = ShopPresenceInterval::fromReader(Reader::of(['furni' => ['kind' => 'furni', 'id' => 'seaside_c26_chestb', 'name' => 'Strandkist'], 'amount' => 3, 'offer_id' => 77120,
            'pages' => [['page_id' => 2019004, 'name' => 'Strandkist']], 'price' => ['credits' => 3, 'points' => 0, 'point_type' => null],
            'first_seen_at' => '2026-08-04T06:00:00Z', 'last_seen_at' => '2026-09-17T06:00:00Z', 'open' => true,
            'timing' => ['detected_at' => '2026-08-04T06:00:00Z', 'occurred_at' => null, 'basis' => 'scrape_diff', 'earliest' => '2026-08-04T00:00:00Z', 'latest' => '2026-08-04T06:00:00Z']]));

        self::assertSame(['seaside_c26_chestb', 3, 77120, true], [$interval->furni->id, $interval->amount, $interval->offerId, $interval->open]);
        self::assertSame('2026-08-04T00:00:00+00:00', $interval->timing->earliest?->format(DATE_ATOM));
    }
}
