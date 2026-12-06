<?php

declare(strict_types=1);

namespace Furni\Results\Clothing;

use Furni\Data\Clothing\ClothingSummary;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A wearable found by enumeration (the clothing list). The root is its
 * `summary`; `detail` is available through `with(ClothingData::Details)`. An entry shares its
 * page's `meta()`, `response()` and `execution()`.
 */
final readonly class ClothingEntry extends ClothingResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public ClothingSummary $summary,
        ResultContext $context,
        array $relations = [],
    ) {
        parent::__construct($summary->classname, $summary->name, $summary->nameHotel, $summary->gender, $context, $relations);
    }
}
