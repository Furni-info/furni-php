<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\FurniData;
use Furni\Hotel;

final class CraftingContextTest extends FansiteTestCase
{
    public function test_crafting_table_page(): void
    {

        $table = $this->fansite()->hotel(Hotel::NL)->recipes()->table('bazaar_c17_colourbucket')->get();

        foreach ($table->recipes as $recipe) {
            self::assertNotEmpty($recipe->ingredients);
            self::assertSame('nl', $recipe->valuation?->hotel->value);
        }
    }

    public function test_unread_table_is_known_empty_not_recipe_less(): void
    {

        $table = $this->fansite()->recipes()->table('crafting_table_wood')->get();

        self::assertTrue($table->isEmpty());
        self::assertSame('recipes-not-read', $table->meta()->availability->reason);
    }

    public function test_ingredient_uses_from_a_furni_page(): void
    {

        $item = $this->fansite()->hotel(Hotel::NL)->furni()->with(FurniData::Recipes)->get('bazaar_c17_dyeblue');

        self::assertTrue($item->recipes->isIngredient);
        self::assertSame(15, $item->recipes->asIngredient[0]->valuation?->ingredientCost);
    }
}
