<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Catalogue;

use Furni\Client;
use Furni\Data\Recipes\RecipeSummary;
use Furni\Enums\Acquisition;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Gender;
use Furni\Enums\LootSource;
use Furni\Enums\PromoColorMethod;
use Furni\Enums\ProvenanceKind;
use Furni\Enums\RefKind;
use Furni\Enums\TimingBasis;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Profile;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use Furni\Tests\Support\FurniServer;
use PHPUnit\Framework\TestCase;

/**
 * typed hydration and the meaning of the data for clothing, bundles, recipes and
 * crackables, from contract fixtures and **synthetic** variants (named as such).
 */
final class CatalogueHydrationTest extends TestCase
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

    public function test_a_wearable_keeps_palette_ids_slots_layers_and_promo_derivations(): void
    {
        $hair = $this->client()->hotel(Hotel::NL)->clothing()->get('clothing_harajukuhair');
        $d = $hair->detail;

        self::assertSame(['clothing_harajukuhair', 'Harajuku Haar', Hotel::NL, Gender::Unisex], [$hair->classname, $hair->name, $hair->nameHotel, $hair->gender]);
        self::assertSame([['hr', 3871, Gender::Unisex, true, 1]], array_map(static fn($p) => [$p->part, $p->setId, $p->gender, $p->colorable, $p->colorSlots], $d->parts));
        self::assertSame([2, true, [[45, 'F6D059'], [61, '2D2D2D']]], [$d->palette->id, $d->palette->colorable, array_map(static fn($c) => [$c->id, $c->hex], $d->palette->colors)]);
        self::assertSame([PromoColorMethod::Mask, 0.93], [$d->promoColors[0]->method, $d->promoColors[0]->confidence], 'a derived presentation default, with its confidence');
        self::assertSame(['hair'], $d->sections);
        self::assertTrue($d->capabilities->isClothing);
        self::assertSame([25, Acquisition::Shop, 2019], [$d->catalog->listPrice?->diamonds, $d->catalog->acquisition, $d->catalog->releaseYear]);
        self::assertSame(ProvenanceKind::Derived, $d->meta()->provenance->fields['promo_colors'] ?? null, 'promo colours are derived, not game facts');
    }

    public function test_the_clothing_list_carries_parts_and_gender_and_detail_localizes_without_filtering(): void
    {
        $client = $this->client();
        $page = $client->hotel(Hotel::NL)->clothing()->filter(part: 'hr')->page(limit: 24);

        self::assertSame([['hr'], Gender::Unisex], [$page->first()?->summary->parts, $page->first()?->gender]);
        self::assertSame(Gender::Female, $page->toArray()[1]->summary->gender);
        self::assertNull($page->toArray()[1]->summary->line);

        $canonical = $client->clothing()->get('clothing_harajukuhair');
        self::assertSame([Hotel::COM, 'Harajuku Hair'], [$canonical->nameHotel, $canonical->name], 'the locale actually served');
    }

    public function test_part_types_mark_base_body_parts(): void
    {
        $parts = $this->client()->clothing()->parts()->list();

        self::assertCount(4, $parts);
        self::assertSame([true, 'Hair', 'hair'], [$parts->first()?->basePart, $parts->first()?->name, $parts->first()?->section]);
        self::assertFalse($parts->toArray()[3]->basePart, 'a hat is an item, not a body part');
    }

    public function test_a_bundle_keeps_distinct_count_quantities_exclusivity_and_an_incomplete_valuation(): void
    {
        $bundle = $this->client()->hotel(Hotel::NL)->bundles()->get('rotating_roomdeal10');
        $d = $bundle->detail;

        self::assertSame(['rotating_roomdeal10', 'Braziliaanse Carnaval Kamer'], [$bundle->code, $bundle->name]);
        self::assertSame(3, $d->furniCount, 'distinct items');
        self::assertSame([1, 2, 4], array_map(static fn($i) => $i->quantity, $d->items), 'copies per item: 7 in all, not the count');
        self::assertSame([false, true, false], array_map(static fn($i) => $i->isExclusive, $d->items));
        self::assertSame(1, $d->exclusiveCount);
        self::assertSame([40, null, 5], array_map(static fn($i) => $i->price, $d->items), 'an unknown price stays null');
        self::assertSame([Hotel::NL, 60, false, 2], [$d->valuation?->hotel, $d->valuation?->totalValue, $d->valuation?->complete, $d->valuation?->pricedItems], 'a lower bound, relayed');
        self::assertNull($d->description);
        self::assertFalse($d->inShop);
        self::assertSame(RefKind::Furni, $d->items[0]->furni->kind);
        self::assertSame([TimingBasis::Capture, 'BRC01'], [$d->releases[0]->timing->basis, $d->releases[0]->badge?->id]);
        self::assertNull($d->releases[1]->badge);
        self::assertSame('2014-02-24', $d->firstReleaseSeenAt?->format('Y-m-d'), 'an observed bound');
        self::assertSame([Hotel::NL], $d->meta()->coverage?->hotels, 'observations stay NL\'s on any hotel context');
        self::assertSame(1, $this->transport->sentCount(), 'items are references: never expanded');
    }

    public function test_a_bundle_without_a_hotel_has_no_valuation(): void
    {
        // SYNTHETIC: the canonical answer of the same bundle (no valuation, no item prices).
        $client = $this->client();
        $data = Fixtures::with(Fixtures::data('bundles.rotating_roomdeal10@hotel=nl'), 'valuation', null);
        $this->server->on('/bundles/rotating_roomdeal10', MockResponse::envelope($data));

        self::assertNull($client->bundles()->get('rotating_roomdeal10')->detail->valuation);
    }

    public function test_a_recipe_keeps_quantities_tables_and_its_alternatives(): void
    {
        $client = $this->client();
        $recipe = $client->hotel(Hotel::NL)->recipes()->get('bazaar_c17_curtainblue');
        $d = $recipe->detail;

        self::assertSame(['bazaar_c17_curtainblue', 'bazaar_c17_colourbucket', 1, 2], [$recipe->output->id, $recipe->table->id, $d->outputQuantity, $d->ingredientCount]);
        self::assertSame([[1, 12], [1, 3]], array_map(static fn($i) => [$i->quantity, $i->price], $d->ingredients));
        self::assertSame([15, 40, true], [$d->valuation?->ingredientCost, $d->valuation?->outputPrice, $d->valuation?->complete]);
        self::assertCount(1, $d->alternatives, 'kept, never chosen or merged');
        $alternative = $d->alternatives[0];
        self::assertSame(['crafting_table_wood', 2, null, false], [$alternative->table->id, $alternative->ingredients[1]->quantity, $alternative->ingredients[1]->price, $alternative->valuation?->complete]);

        $canonical = $client->recipes()->get('bazaar_c17_curtainblue');
        self::assertNull($canonical->detail->valuation, 'canonical and hotel-valued answers stay distinct');
        self::assertSame([null, null], array_map(static fn($i) => $i->price, $canonical->detail->ingredients));
    }

    public function test_the_recipe_graph_lists_alternatives_as_separate_recipes(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->recipes()->filter(ingredient: 'bazaar_c17_curtain')->page(limit: 3);

        self::assertSame(['bazaar_c17_colourbucket', 'bazaar_c17_colourbucket', 'crafting_table_wood'], array_map(static fn($r) => $r->table->id, $page->toArray()));
        self::assertSame(2, count(array_filter($page->toArray(), static fn($r) => $r->output->id === 'bazaar_c17_curtainblue')), 'two recipes for one output');
        self::assertSame([null, false], [$page->toArray()[1]->summary->valuation?->outputPrice, $page->toArray()[1]->summary->valuation?->complete]);
    }

    public function test_a_whole_crafting_table_and_an_unread_one(): void
    {
        $client = $this->client();
        $table = $client->hotel(Hotel::NL)->recipes()->table('bazaar_c17_colourbucket')->get();

        self::assertSame([3, 3], [$table->recipeCount, count($table)], 'both pages');
        self::assertSame(['bazaar_c17_curtainblue', 'bazaar_c17_curtainred', 'bazaar_c17_pillows'], array_map(static fn(RecipeSummary $r) => $r->output->id, $table->recipes));
        self::assertSame(2, $table->recipes[2]->outputQuantity);
        self::assertFalse($table->recipesNotRead());
        self::assertSame(2, $table->execution()->network);

        $unread = $client->recipes()->table('crafting_table_wood')->get();
        self::assertTrue($unread->isEmpty());
        self::assertTrue($unread->recipesNotRead(), 'not read yet: it may still craft things');
        self::assertSame(AvailabilityState::KnownEmpty, $unread->meta()->availability->state);

        $tables = $client->hotel(Hotel::NL)->recipes()->tables()->page(limit: 5);
        self::assertSame([[3, 3], [0, 0]], array_map(static fn($t) => [$t->recipeCount, $t->outputCount], $tables->toArray()));
    }

    public function test_a_container_keeps_packs_drops_and_unknowns_apart(): void
    {
        $chest = $this->client()->hotel(Hotel::NL)->crackables()->get('seaside_c26_chest');
        $d = $chest->detail;

        self::assertSame(['seaside_c26_chest', 1, 3, 2, LootSource::Furni], [$chest->classname, $d->crackCount, $d->uniqueDrops, $d->packCount, $d->source]);
        self::assertNull($d->observedDrops, 'null in V1, never 0');
        self::assertCount(2, $d->lootTable->packs);
        foreach ($d->lootTable->packs as $pack) {
            self::assertNull($pack->probability, 'unknown odds stay null: no equal odds are inferred');
            self::assertNull($pack->observedDrops);
        }
        self::assertSame([2, 1], [$d->lootTable->packs[0]->items[1]->amount, count($d->lootTable->packs[1]->items)]);
        self::assertSame([Hotel::NL, 4, 2, null, false], [$d->valuation?->hotel, $d->valuation?->containerPrice, $d->valuation?->minPackValue, $d->valuation?->maxPackValue, $d->valuation?->complete]);
    }

    public function test_crackable_summaries_keep_their_source(): void
    {
        $page = $this->client()->hotel(Hotel::NL)->crackables()->sortBy('-unique_drops')->page(limit: 2);

        self::assertSame([LootSource::ArchiveHabbodex, 30, null], [$page->first()?->summary->source, $page->first()?->summary->uniqueDrops, $page->first()?->summary->observedDrops]);
        self::assertSame('YzM', $page->nextCursor);
    }

    public function test_results_serialize_and_contract_violations_are_unexpected(): void
    {
        $client = $this->client();
        $bundle = $client->hotel(Hotel::NL)->bundles()->get('rotating_roomdeal10');
        $copy = unserialize(serialize($bundle));
        self::assertEquals($bundle, $copy);

        $this->server->on('/crackables/broken', MockResponse::envelope(Fixtures::with(Fixtures::data('crackables.seaside_c26_chest@hotel=nl'), 'loot_table', null, unset: true)));
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('data.loot_table');
        $client->crackables()->get('broken');
    }
}
