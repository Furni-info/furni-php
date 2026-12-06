<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use DateTimeInterface;
use Furni\Data\Market\PriceRow;
use Furni\Enums\FurniType;
use Furni\Enums\PriceState;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\PriceSort;

/**
 * The modifiers and rows of market.prices, shared by its unbounded and bounded queries.
 *
 * @internal
 */
trait PriceModifiers
{
    /**
     * Narrows the price heads; calls merge, null means "not set".
     *
     * @param PriceState|string|null        $state        heads in one state (`PriceState::Expired` finds expiries,
     *                                                    which a delta never shows)
     * @param int|null                      $minPrice     on `current_price`; heads without one are excluded
     * @param int|null                      $maxPrice     on `current_price`; heads without one are excluded
     * @param DateTimeInterface|string|null $changedSince heads whose `freshness.as_of` is later. For delta
     *                                                    polling use `watch()`, which keeps the watermark
     *                                                    (the previous walk's oldest `meta.freshness.as_of`
     *                                                    minus 60 s) and deduplicates; never your own clock
     */
    public function filter(
        PriceState|string|null $state = null,
        ?string $category = null,
        ?string $line = null,
        FurniType|string|null $type = null,
        ?bool $tradeable = null,
        ?bool $ltd = null,
        ?int $minPrice = null,
        ?int $maxPrice = null,
        DateTimeInterface|string|null $changedSince = null,
    ): static {
        return $this->filtered([
            'state' => $state, 'category' => $category, 'line' => $line, 'type' => $type, 'tradeable' => $tradeable,
            'ltd' => $ltd, 'min_price' => $minPrice, 'max_price' => $maxPrice, 'changed_since' => $changedSince,
        ]);
    }

    /** Orders the heads: `PriceSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(PriceSort|string $sort): static
    {
        $wire = $sort instanceof PriceSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('market.prices'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    protected function row(Reader $r): PriceRow
    {
        return PriceRow::fromReader($r);
    }
}
