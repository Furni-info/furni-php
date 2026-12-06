<?php

declare(strict_types=1);

namespace Furni\Results\Bundles;

use Furni\Data\Bundles\BundleSummary;
use Furni\Results\Relation;
use Furni\Results\ResultContext;

/**
 * A room bundle found by enumeration (the bundle list). The root is its
 * `summary`; `detail` is available through `with(BundleData::Details)`. An entry shares its
 * page's `meta()`, `response()` and `execution()`.
 */
final readonly class BundleEntry extends BundleResult
{
    /**
     * @internal
     *
     * @param list<Relation<object>> $relations
     */
    public function __construct(
        public BundleSummary $summary,
        ResultContext $context,
        array $relations = [],
    ) {
        parent::__construct($summary->code, $summary->name, $context, $relations);
    }
}
