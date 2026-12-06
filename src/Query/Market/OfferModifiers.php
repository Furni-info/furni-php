<?php

declare(strict_types=1);

namespace Furni\Query\Market;

use DateTimeInterface;
use Furni\Data\Market\MarketEntry;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\OfferSort;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Query\Furni\FurniQuery;
use Furni\Results\Furni\FurniResult;
use InvalidArgumentException;

/**
 * The modifiers and rows of market.offers, shared by its unbounded and bounded queries.
 *
 * @internal
 */
trait OfferModifiers
{
    /**
     * Narrows the book; calls merge, null means "not set".
     *
     * @param string|Ref|FurniResult|null   $classname   one item
     * @param bool|null                     $ltd         true: listings only; false: groups only
     * @param int|null                      $serial      one serial; needs `classname` (pass both in one call)
     * @param int|null                      $minPrice    on `price`
     * @param int|null                      $maxPrice    on `price`
     * @param DateTimeInterface|string|null $listedSince entries first seen after
     */
    public function filter(
        string|Ref|FurniResult|null $classname = null,
        ?bool $ltd = null,
        ?int $serial = null,
        ?int $minPrice = null,
        ?int $maxPrice = null,
        DateTimeInterface|string|null $listedSince = null,
    ): static {
        $query = $this->filtered([
            'classname' => $classname === null ? null : FurniQuery::classnameOf($classname), 'ltd' => $ltd, 'serial' => $serial,
            'min_price' => $minPrice, 'max_price' => $maxPrice, 'listed_since' => $listedSince,
        ]);
        if (isset($query->spec->filters['serial']) && ! isset($query->spec->filters['classname'])) {
            throw new InvalidArgumentException('filter(serial:) needs classname: a serial only identifies a copy within one item.');
        }

        return $query;
    }

    /** Orders the book: `OfferSort::…`, or the wire form; undocumented sorts fail here. */
    public function sortBy(OfferSort|string $sort): static
    {
        $wire = $sort instanceof OfferSort ? $sort->value : $sort;
        ParamSerializer::serialize(Operations::get('market.offers'), ['sort' => $wire], checkRequired: false);

        return $this->withSpec($this->spec->withSort($wire));
    }

    protected function row(Reader $r): MarketEntry
    {
        return MarketEntry::fromReader($r);
    }
}
