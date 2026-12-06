<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Exceptions\RelationNotLoadedException;
use Furni\FurniData;
use Furni\Hotel;
use Furni\HotelData;
use Furni\RelationState;
use Furni\Tests\Support\Synthetic\SyntheticData;
use Furni\Tests\Support\Synthetic\SyntheticEnrichedQuery;
use Furni\Tests\Support\Synthetic\SyntheticWorld;

/**
 * Freezes relation access. Runs on hotels (HotelData::Presence),
 * a synthetic family and the furni families.
 */
final class RelationStatesTest extends FansiteTestCase
{
    // ----

    public function test_unrequested_presence_throws_with_the_fix_in_the_message(): void
    {
        $hotel = $this->fansite()->hotels()->list()->for(Hotel::NL);
        self::assertNotNull($hotel);

        self::assertFalse($hotel->loaded(HotelData::Presence));
        self::assertNull($hotel->presence ?? null);                                 // ?? never throws
        self::assertSame(RelationState::NotRequested, $hotel->relation(HotelData::Presence)->state);

        $this->expectException(RelationNotLoadedException::class);
        $this->expectExceptionMessage('Add HotelData::Presence to ->with(...)');
        self::read(static fn() => $hotel->presence);
    }

    public function test_loaded_empty_relation_is_data_not_null(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 0];
        $entry = SyntheticEnrichedQuery::on($this->fansiteWith($world))->with(SyntheticData::Parts)->first();
        self::assertNotNull($entry);

        self::assertTrue($entry->loaded(SyntheticData::Parts));
        self::assertSame([], $entry->parts->parts);
    }

    public function test_not_applicable_relation_makes_no_request(): void
    {
        $page = SyntheticEnrichedQuery::on($this->fansiteWith(SyntheticWorld::entries(2)))->with(SyntheticData::Badge)->page(limit: 2);

        self::assertSame(RelationState::NotApplicable, $page->toArray()[1]->relation(SyntheticData::Badge)->state);
        self::assertSame(2, $this->transport->sentCount());                         // root + entry 0's badge only
    }

    public function test_results_serialize_with_relation_states_and_no_client(): void
    {
        $world = SyntheticWorld::entries(1);
        $entry = SyntheticEnrichedQuery::on($this->fansiteWith($world))->with(SyntheticData::Notes)->first();
        $copy = unserialize(serialize($entry));
        self::assertInstanceOf(\Furni\Tests\Support\Synthetic\SyntheticEntry::class, $copy);

        self::assertTrue($copy->loaded(SyntheticData::Notes));
        self::assertFalse($copy->loaded(SyntheticData::Parts));
        self::assertSame('notes for 0', $copy->notes->text);
        self::assertSame(2, $this->transport->sentCount(), 'reading the copy made no request');
    }

    private static function read(\Closure $read): mixed
    {
        return $read();
    }

    // ---- the same states on furni results ----

    public function test_unrequested_relation_throws_with_the_fix_in_the_message(): void
    {

        $item = $this->fansite()->furni()->get('throne');

        self::assertFalse($item->loaded(FurniData::Revisions));
        self::assertNull($item->revisions ?? null);                                 // ?? never throws
        self::assertSame(RelationState::NotRequested, $item->relation(FurniData::Revisions)->state);

        $this->expectException(RelationNotLoadedException::class);
        $this->expectExceptionMessage('Add FurniData::Revisions to ->with(...)');
        $item->revisions;
    }

    public function test_loaded_empty_is_data_not_null(): void
    {

        $item = $this->fansite()->furni()->with(FurniData::Bundles)->get('throne');

        self::assertTrue($item->loaded(FurniData::Bundles));
        self::assertTrue($item->bundles->isEmpty());
        self::assertSame('not-in-any-bundle', $item->bundles->meta()->availability->reason);
    }

    public function test_not_applicable_relation(): void
    {

        $item = $this->fansite()->furni()->with(FurniData::Clothing)->get('throne');

        self::assertSame(RelationState::NotApplicable, $item->relation(FurniData::Clothing)->state);
        self::assertSame(1, $this->transport->sentCount());                         // no doomed /clothing/throne request
    }

    public function test_results_serialize_with_relation_states(): void
    {

        $item = $this->fansite()->furni()->with(FurniData::Names)->get('throne');
        $copy = unserialize(serialize($item));

        self::assertTrue($copy->loaded(FurniData::Names));
        self::assertFalse($copy->loaded(FurniData::Revisions));
        self::assertSame($item->names->raw(), $copy->names->raw());
    }
}
