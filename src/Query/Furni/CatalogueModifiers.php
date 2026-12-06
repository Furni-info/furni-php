<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use DateTimeInterface;
use Furni\Enums\FurniType;
use Furni\FurniData;
use Furni\FurniSort;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Enrichable;

/**
 * The catalogue's modifiers, shared by the unbounded and the `take(n)`-bounded catalogue queries.
 * Immutable and I/O-free; documented vocabularies are validated where they are written.
 *
 * @internal
 */
trait CatalogueModifiers
{
    use Enrichable;

    /**
     * Narrows the catalogue (`/furni` filters). Calls merge; a later non-null value wins; null means
     * "not set" and nothing unset is ever sent. On a hotel context the catalogue is also limited to
     * items that hotel carries (the endpoint's contract), independently of these filters.
     *
     * @param string|null                   $nameContains wire `q`: a substring of the name or classname (for ranked
     *                                                    matching use `search()`)
     * @param DateTimeInterface|string|null $changedSince items whose catalogue entry or revision changed after. For
     *                                                    delta polling pass the previous complete walk's
     *                                                    `meta()->freshness->asOf` minus one catalogue refresh
     *                                                    interval (300 s), and deduplicate by classname; never
     *                                                    your own clock
     */
    public function filter(
        ?string $category = null,
        ?string $line = null,
        FurniType|string|null $type = null,
        ?bool $tradeable = null,
        ?bool $rare = null,
        ?bool $ltd = null,
        ?bool $nft = null,
        ?bool $clothing = null,
        ?bool $wall = null,
        ?bool $released = null,
        ?int $releaseYear = null,
        ?string $nameContains = null,
        DateTimeInterface|string|null $changedSince = null,
    ): static {
        return $this->filtered([
            'category' => $category, 'line' => $line, 'type' => $type, 'tradeable' => $tradeable, 'rare' => $rare,
            'ltd' => $ltd, 'nft' => $nft, 'clothing' => $clothing, 'wall' => $wall, 'released' => $released,
            'release_year' => $releaseYear, 'q' => $nameContains, 'changed_since' => $changedSince,
        ]);
    }

    /** Orders the catalogue: `FurniSort::ReleaseDesc`, or the wire form (`'-release'`); undocumented sorts fail here. */
    public function sortBy(FurniSort|string $sort): static
    {
        $wire = $sort instanceof FurniSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('furni.index'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** Attach data to every entry; calls accumulate. Loaded root-first, concurrently, deduplicated. */
    public function with(FurniData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }
}
