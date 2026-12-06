<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\Data\Furni\FurniSummary;
use Furni\Execution\Relations\FurniRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Results\Furni\FurniEntry;
use Furni\Results\ResultContext;

/**
 * How catalogue-shaped lists (the catalogue, a line's items) read their rows: a `FurniSummary`
 * root per row, finished as a `FurniEntry` with its relations and the context it shares.
 *
 * @internal
 */
trait CatalogueRows
{
    protected function row(Reader $r): FurniSummary
    {
        return FurniSummary::fromReader($r);
    }

    protected function attach(mixed $root, array $relations, ResultContext $context): FurniEntry
    {
        return new FurniEntry($root instanceof FurniSummary ? $root : throw new \LogicException('A catalogue row is a FurniSummary.'), $context, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return FurniRelations::registry();
    }
}
