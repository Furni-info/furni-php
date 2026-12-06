<?php

declare(strict_types=1);

namespace Furni\Query\Recipes;

use Furni\Data\Recipes\RecipeDetail;
use Furni\Execution\FanOut;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Query\Query;
use Furni\Query\Terminal;
use Furni\Results\Recipes\Recipe;
use Furni\Support\Deadline;

/**
 * One exact lookup (`recipes.show`), root first, then its relations. Built by `get()`, `find()`
 * and the multi-gets; callers never hold one.
 *
 * @internal
 */
final class RecipeLookup extends Query
{
    /** The result, or null when the root was not found and `$missingIsNull` (find). */
    public function lookup(bool $missingIsNull, ?FanOut $fanOut = null, ?Deadline $deadline = null): ?Recipe
    {
        $found = $this->executeOne(RecipeDetail::fromReader(...), $missingIsNull, $fanOut, $deadline);

        return $found === null ? null : new Recipe($found[0], $found[2], $found[1]);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::recipes();
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::Get;
    }

    protected function rootMax(): int
    {
        return 1;
    }
}
