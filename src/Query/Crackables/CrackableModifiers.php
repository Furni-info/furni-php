<?php

declare(strict_types=1);

namespace Furni\Query\Crackables;

use Furni\CrackableData;
use Furni\CrackableSort;
use Furni\Data\Crackables\CrackableSummary;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Enrichable;
use Furni\Query\Furni\FurniQuery;
use Furni\Results\Crackables\CrackableEntry;
use Furni\Results\Furni\FurniResult;
use Furni\Results\ResultContext;

/**
 * The modifiers and rows of the crackables.index list, shared by its unbounded and bounded queries.
 * Immutable and I/O-free; documented vocabularies are validated where they are written.
 *
 * @internal
 */
trait CrackableModifiers
{
    use Enrichable;

    /**
     * Narrows the crackable list (`/crackables` filters); calls merge, null means "not set".
     *
     * @param string|Ref|FurniResult|null $drops  containers that can drop this item
     * @param string|null                 $source the filter vocabulary: `furni` (learned on NL) or `archive`
     *                                            (the output field says `archive:habbodex`)
     */
    public function filter(string|Ref|FurniResult|null $drops = null, ?string $source = null): static
    {
        return $this->filtered(['drops' => $drops === null ? null : FurniQuery::classnameOf($drops), 'source' => $source]);
    }

    /** Orders the list: `CrackableSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(CrackableSort|string $sort): static
    {
        $wire = $sort instanceof CrackableSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('crackables.index'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated. */
    public function with(CrackableData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    protected function row(Reader $r): CrackableSummary
    {
        return CrackableSummary::fromReader($r);
    }

    protected function attach(mixed $root, array $relations, ResultContext $context): CrackableEntry
    {
        return new CrackableEntry($root instanceof CrackableSummary ? $root : throw new \LogicException('A row is a CrackableSummary.'), $context, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::crackables();
    }
}
