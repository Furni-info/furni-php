<?php

declare(strict_types=1);

namespace Furni\Query\Clothing;

use DateTimeInterface;
use Furni\ClothingData;
use Furni\ClothingSort;
use Furni\Data\Clothing\ClothingSummary;
use Furni\Enums\Gender;
use Furni\Execution\Relations\CatalogueRelations;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Enrichable;
use Furni\Results\Clothing\ClothingEntry;
use Furni\Results\ResultContext;

/**
 * The modifiers and rows of the clothing.index list, shared by its unbounded and bounded queries.
 * Immutable and I/O-free; documented vocabularies are validated where they are written.
 *
 * @internal
 */
trait ClothingModifiers
{
    use Enrichable;

    /**
     * Narrows the clothing list (`/clothing` filters); calls merge, null means "not set". On a hotel
     * context the list is that hotel's: names localized, only items it carries.
     *
     * @param string|null                   $part   a figure part type (`hr`, `ch`, …)
     * @param Gender|string|null            $gender the declared gender (or 'M', 'F', 'U'); `Gender::Unisex` is a valid filter
     * @param DateTimeInterface|string|null $changedSince
     */
    public function filter(
        ?string $part = null,
        Gender|string|null $gender = null,
        ?bool $colorable = null,
        ?bool $tradeable = null,
        ?bool $ltd = null,
        ?bool $nft = null,
        ?bool $rare = null,
        ?string $line = null,
        ?int $releaseYear = null,
        DateTimeInterface|string|null $changedSince = null,
    ): static {
        return $this->filtered([
            'part' => $part, 'gender' => $gender, 'colorable' => $colorable, 'tradeable' => $tradeable, 'ltd' => $ltd,
            'nft' => $nft, 'rare' => $rare, 'line' => $line, 'release_year' => $releaseYear, 'changed_since' => $changedSince,
        ]);
    }

    /** Orders the list: `ClothingSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(ClothingSort|string $sort): static
    {
        $wire = $sort instanceof ClothingSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('clothing.index'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /**
     * Each row also carries the figure sets the item grants (`ClothingSummary::$partSets`), embedded
     * by the server in the same request. A page then costs 3 instead of 2 (cost units).
     */
    public function withPartSets(): static
    {
        return $this->filtered(['include' => 'part_sets']);
    }

    /** Attach data to every entry; calls accumulate. Loaded after the page, concurrently, deduplicated. */
    public function with(ClothingData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }

    protected function row(Reader $r): ClothingSummary
    {
        return ClothingSummary::fromReader($r);
    }

    protected function attach(mixed $root, array $relations, ResultContext $context): ClothingEntry
    {
        return new ClothingEntry($root instanceof ClothingSummary ? $root : throw new \LogicException('A row is a ClothingSummary.'), $context, $relations);
    }

    protected static function relationRegistry(): RelationRegistry
    {
        return CatalogueRelations::clothing();
    }
}
