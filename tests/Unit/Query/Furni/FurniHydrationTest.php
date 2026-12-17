<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Client;
use Furni\Data\Furni\Line;
use Furni\Data\Furni\Revision;
use Furni\Enums\Acquisition;
use Furni\Enums\AvailabilityState;
use Furni\Enums\FurniType;
use Furni\Enums\Gender;
use Furni\Enums\LootSource;
use Furni\Enums\PromoColorMethod;
use Furni\Enums\RefKind;
use Furni\Enums\RevisionSource;
use Furni\Enums\TimingBasis;
use Furni\Enums\TransitionKind;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\FurniData;
use Furni\Hotel;
use Furni\Profile;
use Furni\RelationState;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\Furni\FurniItem;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\FurniServer;
use PHPUnit\Framework\TestCase;

/**
 * typed hydration and null semantics of every furni model, from contract fixtures and
 * **synthetic** overrides (named as such) for the edge cases the fixtures do not show.
 */
final class FurniHydrationTest extends TestCase
{
    private MockTransport $transport;

    private FurniServer $server;

    private function client(): Client
    {
        $this->server = new FurniServer();
        $this->transport = $this->server->transport();
        $clock = new FakeClock();

        return Furni::client('test-key', transport: $this->transport, clock: $clock, sleeper: new FakeSleeper($clock), profile: Profile::interactive()->with(transportRetries: 0));
    }

    /** @return array<array-key, mixed> a fixture's `data` */
    private static function data(string $fixture): array
    {
        return Fixtures::data($fixture);
    }

    public function test_an_item_detail_is_fully_typed(): void
    {
        $item = $this->client()->hotel(Hotel::NL)->furni()->get('throne');
        $d = $item->detail;

        self::assertSame(['throne', 'Troon', Hotel::NL, FurniType::Floor, 'chair', 'rare'], [$item->classname, $item->name, $item->nameHotel, $item->type, $item->category, $item->line]);
        self::assertSame("Alleen voor belangrijke Habbo's", $d->description);
        self::assertSame(61856, $d->revision);
        self::assertTrue(! $d->capabilities->rare && $d->capabilities->hasRevisions && ! $d->capabilities->inBundles && ! $d->capabilities->isClothing);
        self::assertNull($d->catalog->listPrice);
        self::assertSame([Acquisition::Rare, 2001, false, true, false, false], [$d->catalog->acquisition, $d->catalog->releaseYear, $d->catalog->isRare, $d->catalog->isTradeable, $d->catalog->isNft, $d->catalog->isLtd]);
        self::assertNotNull($d->facts);
        self::assertSame([1, 1, 1.0], [$d->facts->dimensions->x, $d->facts->dimensions->y, $d->facts->dimensions->z]);
        self::assertTrue($d->facts->behaviours->sit);
        self::assertTrue($d->facts->behaviours->declared?->stack, 'furnidata declares all four on the throne');
        self::assertSame([2, 4], $d->facts->directions);
        self::assertNull($d->facts->specialType);
        self::assertSame('furniture_basic', $d->facts->logicType);
        self::assertSame([3, '2026-01-30', '2019-04-02'], [$d->observations->revisionCount, $d->observations->firstSeenAt->format('Y-m-d'), $d->observations->latestRevisionAt?->format('Y-m-d')]);
        self::assertSame(Hotel::known(), $d->hotels);
        self::assertTrue($d->isCarriedBy(Hotel::TR));
        self::assertSame(Hotel::NL, $d->meta()->hotel);
        self::assertTrue($item->loaded(FurniData::Details), 'the root is the detail');
        self::assertSame($d, $item->relation(FurniData::Details)->value());
        self::assertSame(RefKind::Furni, $item->ref()->kind);
        self::assertSame('throne', $item->ref()->id);
        self::assertSame('rare', $d->raw()['line']);
    }

    public function test_a_server_that_does_not_send_declared_still_decodes_with_declared_null(): void
    {
        $b = \Furni\Data\Furni\Behaviours::fromReader(\Furni\Hydration\Reader::of(['sit' => true, 'lay' => false, 'stand' => false, 'stack' => false]));
        self::assertTrue($b->sit);
        self::assertNull($b->declared);

        $b = \Furni\Data\Furni\Behaviours::fromReader(\Furni\Hydration\Reader::of(['sit' => true, 'lay' => false, 'stand' => false, 'stack' => false, 'declared' => ['sit' => true, 'lay' => false, 'stand' => false, 'stack' => false]]));
        self::assertTrue($b->declared?->sit);
        self::assertFalse($b->declared->lay);
    }

    public function test_an_undeclared_behaviour_served_null_after_the_sunset_decodes_as_null(): void
    {
        $b = \Furni\Data\Furni\Behaviours::fromReader(\Furni\Hydration\Reader::of(['sit' => null, 'lay' => null, 'stand' => true, 'stack' => false, 'declared' => ['sit' => false, 'lay' => false, 'stand' => true, 'stack' => true]]));
        self::assertSame([null, null, true, false], [$b->sit, $b->lay, $b->stand, $b->stack]);
        self::assertFalse($b->declared?->sit);
    }

    public function test_localization_fallback_null_description_and_a_facts_group_that_is_not_collected(): void
    {
        $item = $this->client()->hotel(Hotel::NL)->furni()->get('xmas_c26_giftpile');

        self::assertSame(Hotel::COM, $item->nameHotel, 'the locale actually served, not the one asked for');
        self::assertNull($item->detail->description, 'a legitimate null, never borrowed');
        self::assertNull($item->detail->facts, 'no fact at all is held');
        self::assertSame(AvailabilityState::NotCollected, $item->detail->factsAvailability()?->state);
        self::assertSame('assets-not-extracted', $item->detail->factsAvailability()->reason);
        self::assertNull($this->client()->hotel(Hotel::NL)->furni()->get('seaside_c26_chest')->detail->facts?->directions, 'directions not held: unknown, not none');
    }

    public function test_localization_is_not_membership_and_numeric_and_nullable_observations_are_kept(): void
    {
        // SYNTHETIC: an NL-localized detail of an item only COM carries, fractional height, no revision time.
        $data = self::data('furni.throne@hotel=nl');
        $data['hotels'] = ['com'];
        $data = Fixtures::with($data, 'facts.dimensions.z', 0.75);
        $data = Fixtures::with($data, 'facts.directions', []);
        $data = Fixtures::with($data, 'observations.latest_revision_at', null);
        $client = $this->client();
        $this->server->on('/furni/throne', MockResponse::envelope($data, MockResponse::meta(['hotel' => 'nl'])));

        $item = $client->hotel(Hotel::NL)->furni()->get('throne');

        self::assertFalse($item->detail->isCarriedBy(Hotel::NL), 'returned although NL does not carry it');
        self::assertSame(0.75, $item->detail->facts?->dimensions->z);
        self::assertSame([], $item->detail->facts->directions, 'held, and none declared');
        self::assertNull($item->detail->observations->latestRevisionAt);
    }

    public function test_names_are_hotel_independent_rows_with_their_nulls(): void
    {
        $names = $this->client()->hotel(Hotel::DE)->furni()->item('throne')->names()->get();

        self::assertSame('throne', $names->classname);
        self::assertCount(3, $names);
        self::assertSame([2050, 'Throne'], [$names->for(Hotel::COM)?->furniId, $names->for(Hotel::COM)?->name]);
        self::assertNull($names->for(Hotel::FI), 'FI does not carry it');
        self::assertNull($names->for(Hotel::DE)?->description);
        self::assertNull($names->for(Hotel::DE)?->observedAt);
        self::assertSame([Hotel::NL, Hotel::COM, Hotel::DE], array_map(static fn($r) => $r->hotel, iterator_to_array($names)));
        self::assertArrayNotHasKey('hotel', MockTransport::queryOf($this->transport->lastRequest() ?? self::fail()));
    }

    public function test_a_revision_history_and_a_known_empty_history_that_holds_its_baseline(): void
    {
        $client = $this->client();
        $history = $client->furni()->item('throne')->revisions()->get();

        self::assertSame([3, 1, 3], [$history->revisionCount, $history->redrawCount, count($history)]);
        self::assertSame([61856, 45508, 30010], array_map(static fn(Revision $r): int => $r->revision, $history->revisions));
        $latest = $history->latest();
        self::assertNotNull($latest);
        self::assertSame([TimingBasis::Capture, RevisionSource::Wayback, TransitionKind::Redrawn, 4, 45508], [$latest->timing->basis, $latest->source, $latest->transition?->kind, $latest->transition?->spritesRedrawn, $latest->transition?->fromRevision]);
        self::assertSame('2018-11-05', $latest->timing->earliest?->format('Y-m-d'));
        self::assertSame(['description'], $latest->changedFields);
        self::assertTrue($history->revisions[2]->isBaseline);
        self::assertNull($history->revisions[2]->transition, 'null on the baseline');
        self::assertTrue($history->revisions[2]->assets->archived);
        self::assertSame(Fixtures::at(self::data('furni.throne.revisions'), 'revisions.2.assets.swf_sha256'), $history->revisions[2]->assets->swfSha256);
        self::assertSame(AvailabilityState::Available, $history->meta()->availability->state);
        self::assertSame('revisions', $history->meta()->coverage?->dataset);

        $baselineOnly = $client->furni()->item('val_c21_angelwings')->revisions()->get();
        self::assertSame(AvailabilityState::KnownEmpty, $baselineOnly->meta()->availability->state);
        self::assertSame('baseline-only', $baselineOnly->meta()->availability->reason);
        self::assertFalse($baselineOnly->isEmpty(), 'known_empty is not an empty array: the baseline is held');
        self::assertCount(1, $baselineOnly);
    }

    public function test_a_revision_detail_with_its_diff(): void
    {
        $client = $this->client();
        $this->server->on('/furni/throne/revisions/61856', MockResponse::envelope([
            ...Fixtures::arrayAt(self::data('furni.throne.revisions'), 'revisions.0'), 'previous_revision' => 45508,
            'diff' => [['field' => 'description', 'before' => 'Only for important Habbos', 'after' => null]],
        ]));

        $detail = $client->furni()->item('throne')->revision(61856)->get();

        self::assertSame([61856, 45508, false], [$detail->revision, $detail->previousRevision, $detail->isBaseline]);
        self::assertSame('description', $detail->diff[0]->field);
        self::assertNull($detail->diff[0]->after);
        self::assertSame(TransitionKind::Redrawn, $detail->transition?->kind);
        self::assertSame('Redrawn', $detail->transition->kind->label());
    }

    public function test_recipe_and_loot_contexts_are_meaningful_objects_even_when_empty(): void
    {
        $client = $this->client();
        $recipes = $client->hotel(Hotel::NL)->furni()->item('throne')->recipes()->get();
        $loot = $client->hotel(Hotel::NL)->furni()->item('throne')->loot()->get();

        self::assertTrue($recipes->isEmpty());
        self::assertSame(['throne', AvailabilityState::KnownEmpty, 'no-crafting-relations'], [$recipes->furni->id, $recipes->meta()->availability->state, $recipes->meta()->availability->reason]);
        self::assertFalse($loot->isCrackable);
        self::assertNull($loot->lootTable, 'null when not a container');
        self::assertSame([], $loot->dropsFrom);
        self::assertSame('no-loot-relations', $loot->meta()->availability->reason);

        $dye = $client->hotel(Hotel::NL)->furni()->item('bazaar_c17_dyeblue')->recipes()->get();
        $recipe = $dye->asIngredient[0];
        self::assertSame(['bazaar_c17_curtainblue', 1, 'bazaar_c17_colourbucket'], [$recipe->output->id, $recipe->outputQuantity, $recipe->table->id]);
        self::assertSame([12, 3], array_map(static fn($i) => $i->price, $recipe->ingredients));
        self::assertSame([Hotel::NL, 15, 40, true], [$recipe->valuation?->hotel, $recipe->valuation?->ingredientCost, $recipe->valuation?->outputPrice, $recipe->valuation?->complete]);
    }

    public function test_unknown_loot_odds_stay_null_and_are_never_zero(): void
    {
        // SYNTHETIC: a container with an unknown-odds pack, and a drop source from an archive.
        $client = $this->client();
        $this->server->on('/furni/seaside_c26_chest/loot', MockResponse::envelope([
            'furni' => ['kind' => 'furni', 'id' => 'seaside_c26_chest', 'name' => 'Kist'], 'is_crackable' => true,
            'loot_table' => ['crack_count' => 1, 'unique_drops' => 3, 'source' => 'furni', 'packs' => [
                ['items' => [['furni' => ['kind' => 'furni', 'id' => 'seaside_c26_bubbles', 'name' => 'Bellen'], 'amount' => 2]], 'probability' => null, 'observed_drops' => null],
                ['items' => [], 'probability' => 0.25, 'observed_drops' => null],
            ]],
            'drops_from' => [['container' => ['kind' => 'furni', 'id' => 'old_box'], 'crack_count' => 5, 'unique_drops' => 12, 'probability' => null, 'source' => 'archive:habbodex']],
        ]));

        $loot = $client->furni()->item('seaside_c26_chest')->loot()->get();

        $table = $loot->lootTable;
        self::assertNotNull($table);
        self::assertSame([1, 3, LootSource::Furni], [$table->crackCount, $table->uniqueDrops, $table->source]);
        self::assertNull($table->packs[0]->probability, 'unknown odds: null, never 0 and never inferred');
        self::assertNull($table->packs[0]->observedDrops, 'no observed opening: null, never 0');
        self::assertSame(0.25, $table->packs[1]->probability);
        self::assertSame(2, $table->packs[0]->items[0]->amount);
        self::assertSame([LootSource::ArchiveHabbodex, null, 'old_box'], [$loot->dropsFrom[0]->source, $loot->dropsFrom[0]->probability, $loot->dropsFrom[0]->container->id]);
    }

    public function test_bundle_memberships_are_complete_and_relay_distinct_counts(): void
    {
        $client = $this->client();
        $memberships = $client->hotel(Hotel::NL)->furni()->item('roombg_stars')->bundles()->get();

        self::assertSame(2, $this->transport->sentCount(), 'both pages');
        self::assertSame([3, 3, false], [$memberships->bundleCount, count($memberships), $memberships->bundleExclusive]);
        $first = $memberships->bundles[0];
        self::assertSame(['rotating_roomdeal10', RefKind::Bundle, 1, 19, 2], [$first->bundle->id, $first->bundle->kind, $first->quantity, $first->furniCount, $first->exclusiveCount]);
        self::assertSame([320, 20], [$first->price?->credits, $first->price?->diamonds]);
        self::assertNull($memberships->bundles[1]->price);
        self::assertNull($memberships->bundles[1]->firstReleaseSeenAt, 'unknown: null');
        self::assertSame(2, $memberships->execution()->network);

        $none = $client->furni()->item('throne')->bundles()->get();
        self::assertTrue($none->isEmpty());
        self::assertSame('not-in-any-bundle', $none->meta()->availability->reason);
    }

    public function test_lines_categories_resolution_and_upcoming_entries(): void
    {
        $client = $this->client();
        $nl = $client->hotel(Hotel::NL)->furni();
        $this->server
            ->on('/furni/lines', MockResponse::envelope([['line' => 'UA', 'item_count' => 7, 'first_release_year' => 2018], ['line' => 'unlabelled', 'item_count' => 2, 'first_release_year' => null]], MockResponse::meta(['page' => ['count' => 2, 'limit' => 100, 'next_cursor' => null, 'total' => 2]])))
            ->on('/furni/categories', MockResponse::envelope([['category' => 'bed', 'item_count' => 189], ['category' => 'chair', 'item_count' => 612]]))
            ->on('/furni/upcoming', MockResponse::envelope([[...Fixtures::arrayAt(self::data('furni@hotel=nl&limit=48&line=rare&sort=-release'), '0'), 'discovered_at' => '2026-09-14T06:10:00Z', 'color_count' => 3]], MockResponse::meta(['page' => ['count' => 1, 'limit' => 50, 'next_cursor' => null]])));

        $lines = $nl->lines()->page();
        self::assertSame([7, 2018], [$lines->first()?->itemCount, $lines->first()?->firstReleaseYear]);
        self::assertNull($lines->toArray()[1]->firstReleaseYear);
        self::assertInstanceOf(Line::class, $lines->first());

        self::assertSame([['bed', 189], ['chair', 612]], array_map(static fn($c) => [$c->category, $c->itemCount], $nl->categories()->list()->toArray()));

        $resolved = $nl->resolve(18277);
        self::assertSame([RefKind::Furni, 'seaside_c26_chest', 'Kist', Hotel::NL, 18277], [$resolved->kind, $resolved->classname, $resolved->name, $resolved->hotel, $resolved->furniId]);

        $upcoming = $nl->upcoming()->page();
        self::assertNull($upcoming->total, 'upcoming publishes no total');
        $entry = $upcoming->first();
        self::assertSame(['2026-09-14T06:10:00+00:00', 3], [$entry?->discoveredAt?->format(DATE_ATOM), $entry?->colorCount]);
        $plain = $nl->filter(line: 'rare')->sortBy('-release')->page(limit: 48)->first();
        self::assertNull($plain?->discoveredAt, 'not an upcoming entry');
        self::assertNull($plain?->colorCount);
    }

    public function test_the_clothing_relation_hydrates_the_wearable_detail(): void
    {
        // SYNTHETIC: a wearable whose own is_clothing capability is true.
        $client = $this->client();
        $detail = self::data('furni.throne@hotel=nl');
        $detail['classname'] = 'clothing_harajukuhair';
        $detail['type'] = 'clothing';
        $detail = Fixtures::with($detail, 'capabilities.is_clothing', true);
        $this->server
            ->on('/furni/clothing_harajukuhair', MockResponse::envelope($detail, MockResponse::meta(['hotel' => 'nl'])))
            ->on('/clothing/clothing_harajukuhair', MockResponse::envelope([
                'classname' => 'clothing_harajukuhair', 'name' => 'Harajuku Haar', 'name_hotel' => 'nl',
                'capabilities' => Fixtures::arrayAt($detail, 'capabilities'), 'gender' => 'U',
                'parts' => [['part' => 'hr', 'set_id' => 3871, 'gender' => 'U', 'colorable' => true, 'color_slots' => 1]],
                'palette' => ['id' => 3, 'colorable' => true, 'colors' => [['id' => 45, 'hex' => 'F6D059']]],
                'promo_colors' => [['part' => 'hr', 'colors' => ['F6D059'], 'color_ids' => [45], 'confidence' => 0.9, 'method' => 'palette_snap']],
                'hidden_layers' => ['ha'], 'sections' => ['hair'],
                'catalog' => ['list_price' => ['credits' => 3, 'diamonds' => 0, 'duckets' => 0, 'nft' => null], 'acquisition' => 'shop', 'release_year' => 2019],
                'observations' => ['first_seen_at' => '2026-01-30T00:00:00Z'],
            ], MockResponse::meta(['hotel' => 'nl'])));

        $item = $client->hotel(Hotel::NL)->furni()->with(FurniData::Clothing)->get('clothing_harajukuhair');

        $clothing = $item->clothing;
        self::assertSame([Gender::Unisex, 'hr', 3871, 1], [$clothing->gender, $clothing->parts[0]->part, $clothing->parts[0]->setId, $clothing->parts[0]->colorSlots]);
        self::assertSame(['F6D059', 45], [$clothing->palette->colors[0]->hex, $clothing->palette->colors[0]->id]);
        self::assertSame([PromoColorMethod::PaletteSnap, 0.9, [45]], [$clothing->promoColors[0]->method, $clothing->promoColors[0]->confidence, $clothing->promoColors[0]->colorIds]);
        self::assertSame([['ha'], ['hair'], 3, Acquisition::Shop], [$clothing->hiddenLayers, $clothing->sections, $clothing->catalog->listPrice?->credits, $clothing->catalog->acquisition]);
        self::assertTrue($clothing->capabilities->isClothing);
        self::assertSame(RefKind::Clothing, $item->ref()->kind);
        self::assertSame(['hotel' => 'nl'], MockTransport::queryOf($this->transport->sentFor('clothing.show')[0]), 'localized');
    }

    public function test_new_server_values_are_forward_compatible(): void
    {
        $client = $this->client();
        $data = self::data('furni.throne@hotel=nl');
        $data['type'] = 'furnace';
        $data = Fixtures::with($data, 'catalog.acquisition', 'lottery');
        $this->server->on('/furni/throne', MockResponse::envelope($data));

        $item = $client->furni()->get('throne');

        self::assertSame(FurniType::Unrecognized, $item->type);
        self::assertSame(Acquisition::Unrecognized, $item->detail->catalog->acquisition);
        self::assertSame('furnace', $item->detail->raw()['type']);
        self::assertSame('Changed', TransitionKind::Unrecognized->label());
    }

    public function test_a_contract_violation_is_an_unexpected_response(): void
    {
        $client = $this->client();
        $data = self::data('furni.throne@hotel=nl');
        unset($data['capabilities']);
        $this->server->on('/furni/throne', MockResponse::envelope($data));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('data.capabilities');
        $client->furni()->get('throne');
    }

    public function test_results_serialize_with_their_relations_and_reading_makes_no_request(): void
    {
        $client = $this->client();
        $item = $client->hotel(Hotel::NL)->furni()->with(FurniData::Names, FurniData::Revisions, FurniData::Clothing)->get('throne');
        $grid = $client->hotel(Hotel::NL)->furni()->filter(line: 'rare')->sortBy('-release')->page(limit: 48);
        $sent = $this->transport->sentCount();

        $copy = unserialize(serialize($item));
        self::assertInstanceOf(FurniItem::class, $copy);
        self::assertEquals($item, $copy);
        self::assertSame('Throne', $copy->names->for(Hotel::COM)?->name);
        self::assertSame(3, $copy->revisions->revisionCount);
        self::assertSame(RelationState::NotApplicable, $copy->relation(FurniData::Clothing)->state);
        self::assertSame(RelationState::NotRequested, $copy->relation(FurniData::Loot)->state);
        $gridCopy = unserialize(serialize($grid));
        self::assertInstanceOf(\Furni\Results\Page::class, $gridCopy);
        self::assertContainsOnlyInstancesOf(FurniEntry::class, $gridCopy->toArray());
        self::assertSame($sent, $this->transport->sentCount());
    }
}
