<?php

declare(strict_types=1);

namespace Furni\Results\Recipes;

use Furni\Data\Recipes\RecipeDetail;
use Furni\RecipeData;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A recipe found by exact lookup (`get()`/`find()` by output classname): its full `detail`.
 * `RecipeData::Details` is always loaded here (the root is the detail) and never costs a request.
 */
final readonly class Recipe extends RecipeResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public RecipeDetail $detail,
        ResultContext $context,
        array $relations = [],
    ) {
        if (array_filter($relations, static fn(Relation $r): bool => $r->key === RecipeData::Details) === []) {
            $relations[] = Relation::loaded(RecipeData::Details, "recipe for \"{$detail->output->id}\"", $detail, $detail->meta(), $detail->response());
        }
        parent::__construct($detail->output, $detail->table, $context, array_values($relations));
    }
}
