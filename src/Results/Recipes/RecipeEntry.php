<?php

declare(strict_types=1);

namespace Furni\Results\Recipes;

use Furni\Data\Recipes\RecipeSummary;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A recipe found by enumeration (the recipe graph or a table's recipes). The root is its
 * `summary`; `detail` is available through `with(RecipeData::Details)`. An entry shares its
 * page's `meta()`, `response()` and `execution()`.
 */
final readonly class RecipeEntry extends RecipeResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public RecipeSummary $summary,
        ResultContext $context,
        array $relations = [],
    ) {
        parent::__construct($summary->output, $summary->table, $context, $relations);
    }
}
