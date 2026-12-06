<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use Furni\Data\Furni\FurniSummary;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * One ranked search match (`->search($q)`): the matched item's `summary`, its `score` (0–1 trigram
 * similarity of the best-matching localization) and `matchedName` (the localization, or
 * classname, that matched). Relations come from `with()`.
 *
 * A match shares its result list's `meta()`, `response()` and `execution()`.
 */
final readonly class FurniMatch extends FurniResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public FurniSummary $summary,
        public float $score,
        /** Wire `matched_name`. */
        public string $matchedName,
        ResultContext $context,
        array $relations = [],
    ) {
        parent::__construct($summary->classname, $summary->name, $summary->nameHotel, $summary->type, $summary->category, $summary->line, $context, $relations);
    }

    protected function isClothing(): bool
    {
        return $this->summary->capabilities->isClothing;
    }
}
