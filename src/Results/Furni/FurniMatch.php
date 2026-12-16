<?php

declare(strict_types=1);

namespace Furni\Results\Furni;

use Furni\Data\Furni\FurniSummary;
use Furni\Hotel;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * One ranked search match (`->search($q)`): the matched item's `summary`, its `score` (0–1 trigram
 * similarity of the best-matching localization) and `matchedName` (the localization, or
 * classname, that matched) and `matchedHotel` (the hotel whose name text matched, null when the
 * classname matched). Relations come from `with()`.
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
        /** Wire `matched_hotel`: the hotel whose name text matched; null when the classname matched. @since 1.0.0-beta.3 */
        public ?Hotel $matchedHotel,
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
