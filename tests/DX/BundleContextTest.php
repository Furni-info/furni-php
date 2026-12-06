<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\FurniData;
use Furni\Hotel;

final class BundleContextTest extends FansiteTestCase
{
    public function test_bundle_page_semantics(): void
    {

        $bundle = $this->fansite()->hotel(Hotel::NL)->bundles()->get('rotating_roomdeal10');

        self::assertSame(3, $bundle->detail->furniCount);                           // distinct items, not a sum of quantities
        self::assertCount($bundle->detail->furniCount, $bundle->detail->items);
        self::assertFalse($bundle->detail->valuation?->complete);                   // lower bound
    }

    public function test_bundles_containing_an_item(): void
    {

        $item = $this->fansite()->hotel(Hotel::NL)->furni()->with(FurniData::Bundles)->get('roombg_stars');

        self::assertSame($item->bundles->bundleCount, count($item->bundles));       // loaded completely
    }

    public function test_bundle_list_filters(): void
    {

        $inShop = $this->fansite()->hotel(Hotel::NL)->bundles()->filter(inShop: true, contains: 'throne')->take(20)->list();

        $this->assertSent('bundles.index', ['in_shop' => 'true', 'contains' => 'throne', 'hotel' => 'nl', 'limit' => '20']);
        self::assertLessThanOrEqual(20, count($inShop));
    }
}
