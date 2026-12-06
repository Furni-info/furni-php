<?php

declare(strict_types=1);

namespace Furni\Results\Recipes;

use Furni\Data\Recipes\RecipeDetail;
use Furni\Meta\Ref;
use Furni\RecipeData;
use Furni\Results\Aggregate;
use Furni\Results\HasRelations;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * Any recipe result: the exact lookup (`Recipe`) or an entry of the recipe graph or a table's recipes
 * (`RecipeEntry`). The card fields are read from the result's own root; the one relation,
 * `detail` (`RecipeData::Details`), reads the same on both and never makes a request.
 *
 * @property-read RecipeDetail $detail `RecipeData::Details` (the root on a `Recipe`)
 */
abstract readonly class RecipeResult extends Aggregate
{
    use HasRelations;

    /**
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        /** What the recipe makes. */
        public Ref $output,
        /** The crafting table. */
        public Ref $table,
        ResultContext $context,
        array $relations,
    ) {
        parent::__construct($context);
        $this->relations = self::indexRelations($relations);
    }

    /** @return array<string, \UnitEnum> */
    protected static function relationKeys(): array
    {
        return ['detail' => RecipeData::Details];
    }

    protected function relationEntity(): string
    {
        return "recipe for \"{$this->output->id}\"";
    }
}
