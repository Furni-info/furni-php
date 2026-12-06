<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\FurniData;
use Furni\Hotel;

final class FurniDetailPageTest extends FansiteTestCase
{
    public function test_detail_page_loads_root_first_then_relations_concurrently(): void
    {

        $item = $this->fansite()
            ->hotel('nl')
            ->furni()
            ->with(
                FurniData::Names,
                FurniData::Revisions,
                FurniData::Recipes,
                FurniData::Bundles,
                FurniData::Loot,
            )
            ->find('throne');

        self::assertNotNull($item);
        self::assertSame('Troon', $item->name);
        self::assertSame(Hotel::NL, $item->nameHotel);
        self::assertSame([2, 4], $item->detail->facts?->directions);
        self::assertNotNull($item->names->for(Hotel::COM));
        self::assertSame(3, $item->revisions->revisionCount);

        self::assertSame(6, $this->transport->sentCount());                         // detail + 5 relations
        self::assertSame(2, $item->execution()->waves);                             // root first; relations only after it succeeds
        self::assertSame('furni.show', $this->sentOperation(0));
        $this->assertSent('furni.names', ['classname' => 'throne']);    // hotel-independent: no hotel param
        $this->assertSent('furni.recipes', ['classname' => 'throne', 'hotel' => 'nl']);
    }

    public function test_misspelt_classname_costs_one_request_not_six(): void
    {

        $item = $this->fansite()->hotel(Hotel::NL)->furni()
            ->with(FurniData::Names, FurniData::Revisions, FurniData::Recipes, FurniData::Bundles, FurniData::Loot)
            ->find('thorne');

        self::assertNull($item);
        self::assertSame(1, $this->transport->sentCount());                         // no speculative relation requests
    }

    public function test_warm_root_starts_relations_immediately(): void
    {

        $nl = $this->fansite()->hotel(Hotel::NL)->furni();
        $nl->get('throne');                                                         // warms the root in the cache

        $item = $nl->with(FurniData::Revisions)->get('throne');

        self::assertSame(1, $item->execution()->waves);                             // root was a fresh hit
        self::assertSame(1, $item->execution()->network);
    }

    public function test_directions_null_and_empty_stay_distinct(): void
    {

        $nl = $this->fansite()->hotel(Hotel::NL)->furni();

        self::assertNull($nl->get('seaside_c26_chest')->detail->facts?->directions);   // not held: unknown
        self::assertNull($nl->get('xmas_c26_giftpile')->detail->facts);                // no facts at all
    }
}
