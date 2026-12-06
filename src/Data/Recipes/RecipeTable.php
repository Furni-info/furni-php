<?php

declare(strict_types=1);

namespace Furni\Data\Recipes;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;

/**
 * A crafting table with its recipe counts (`/recipes/tables`). A count of 0 means the table's
 * recipes have **not been read yet**, not that it cannot craft anything.
 */
final readonly class RecipeTable
{
    public function __construct(
        public Ref $table,
        /** Wire `recipe_count`. */
        public int $recipeCount,
        /** Wire `output_count`. */
        public int $outputCount,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Ref::fromReader($r->object('table')), $r->int('recipe_count'), $r->int('output_count'));
    }
}
