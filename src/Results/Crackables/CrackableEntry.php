<?php

declare(strict_types=1);

namespace Furni\Results\Crackables;

use Furni\Data\Crackables\CrackableSummary;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A crackable container found by enumeration (the crackable list). The root is its
 * `summary`; `detail` is available through `with(CrackableData::Details)`. An entry shares its
 * page's `meta()`, `response()` and `execution()`.
 */
final readonly class CrackableEntry extends CrackableResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public CrackableSummary $summary,
        ResultContext $context,
        array $relations = [],
    ) {
        parent::__construct($summary->furni, $summary->furni->id, $context, $relations);
    }
}
