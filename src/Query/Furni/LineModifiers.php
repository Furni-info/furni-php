<?php

declare(strict_types=1);

namespace Furni\Query\Furni;

use Furni\FurniData;
use Furni\LineSort;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Enrichable;

/**
 * The modifiers of one furniline's items, shared by its unbounded and bounded queries.
 *
 * @internal
 */
trait LineModifiers
{
    use Enrichable;
    use CatalogueRows;

    /** Orders the line's items (default `Release`; unknown release years sort last either way). */
    public function sortBy(LineSort|string $sort): static
    {
        $wire = $sort instanceof LineSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('furni.line'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    /** Attach data to every item; calls accumulate. */
    public function with(FurniData ...$data): static
    {
        return $this->withRelationKeys(array_values($data));
    }
}
