<?php

declare(strict_types=1);

namespace Furni\Query\Bundles;

use DateTimeInterface;
use Furni\BundleData;
use Furni\BundleSort;
use Furni\Data\Bundles\BundleSummary;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Enrichable;
use Furni\Query\Furni\FurniQuery;
use Furni\Results\Bundles\BundleEntry;
use Furni\Results\Furni\FurniResult;
use Furni\Results\ResultContext;

/**
 * The modifiers and rows of the bundles.index list, shared by its unbounded and bounded queries.
 * Immutable and I/O-free; documented vocabularies are validated where they are written.
 *
 * @internal
 */
trait BundleModifiers
{
    use Enrichable;

    /**
     * Narrows the bundle list (`/bundles` filters); calls merge, null means "not set".
     *
     * @param string|Ref|FurniResult|null   $contains     bundles containing this item (a classname or a furni result)
     * @param bool|null                     $exclusive    bundles with bundle-exclusive items
     * @param bool|null                     $inShop       in the last observed (NL) catalogue
     * @param DateTimeInterface|string|null $changedSince
     */
    public function filter(
        string|Ref|FurniResult|null $contains = null,
        ?bool $exclusive = null,
        ?bool $inShop = null,
        DateTimeInterface|string|null $changedSince = null,
    ): static {
        return $this->filtered([
            'contains' => $contains === null ? null : FurniQuery::classnameOf($contains), 'exclusive' => $exclusive,
            'in_shop' => $inShop, 'changed_since' => $changedSince,
        ]);
    }

    /** Orders the list: `BundleSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(BundleSort|string $sort): static
    {
        $wire = $sort instanceof BundleSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('bundles.index'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated. */
    public function with(BundleData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    protected function row(Reader $r): BundleSummary
    {
        return BundleSummary::fromReader($r);
    }

    protected function attach(mixed $root, array $relations, ResultContext $context): BundleEntry
    {
        return new BundleEntry($root instanceof BundleSummary ? $root : throw new \LogicException('A row is a BundleSummary.'), $context, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::bundles();
    }
}
