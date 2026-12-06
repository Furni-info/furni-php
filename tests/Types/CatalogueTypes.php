<?php

declare(strict_types=1);

namespace Furni\Tests\Types;

use Furni\BundleData;
use Furni\Client;
use Furni\ClothingData;
use Furni\CrackableData;
use Furni\Hotel;
use Furni\RecipeData;

use function PHPStan\Testing\assertType;

/**
 * Static type assertions for the clothing, bundle, recipe and crackable families, checked by
 * PHPStan (never executed).
 */
function catalogueTypes(Client $client): void
{
    $nl = $client->hotel(Hotel::NL);

    assertType('Furni\Results\Page<Furni\Results\Clothing\ClothingEntry>', $nl->clothing()->with(ClothingData::Details)->page(limit: 24));
    assertType('Furni\Results\Clothing\ClothingItem', $nl->clothing()->get('clothing_harajukuhair'));
    assertType('Furni\Data\Clothing\ClothingDetail', $nl->clothing()->with(ClothingData::Details)->page()->toArray()[0]->detail);
    assertType('Furni\Results\ResultList<Furni\Data\Clothing\ClothingPartType>', $nl->clothing()->parts()->list());

    assertType('Furni\Results\ResultList<Furni\Results\Bundles\BundleEntry>', $nl->bundles()->filter(inShop: true)->take(20)->list());
    assertType('Furni\Results\Bundles\Bundle|null', $nl->bundles()->find('rotating_roomdeal10'));
    assertType('Furni\Data\Bundles\BundleValuation|null', $nl->bundles()->get('rotating_roomdeal10')->detail->valuation);
    assertType('Furni\Results\ResultMap<Furni\Results\Bundles\Bundle>', $nl->bundles()->with(BundleData::Details)->findMany(['a']));

    assertType('Furni\Results\Recipes\Recipe', $nl->recipes()->get('bazaar_c17_curtainblue'));
    assertType('list<Furni\Data\Recipes\RecipeSummary>', $nl->recipes()->get('bazaar_c17_curtainblue')->detail->alternatives);
    assertType('Furni\Data\Recipes\CraftingTable', $nl->recipes()->table('bazaar_c17_colourbucket')->get());
    assertType('Furni\Query\Stream<Furni\Results\Recipes\RecipeEntry>', $nl->recipes()->table('bazaar_c17_colourbucket')->with(RecipeData::Details)->stream());
    assertType('Furni\Results\Page<Furni\Data\Recipes\RecipeTable>', $nl->recipes()->tables()->page());

    assertType('Furni\Results\Crackables\Crackable', $nl->crackables()->get('seaside_c26_chest'));
    assertType('float|null', $nl->crackables()->get('seaside_c26_chest')->detail->lootTable->packs[0]->probability);
    assertType('int|null', $nl->crackables()->with(CrackableData::Details)->first()?->summary->observedDrops);
}
