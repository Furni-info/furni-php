<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Results\Relation;

/**
 * What enriching one set of roots produced: each root's relations, and the accounting.
 *
 * @internal
 */
final readonly class Enrichment
{
    /**
     * @param list<list<Relation<object>>> $relations per root, in root order
     * @param list<ExecutionStep>          $steps     relation requests and continuation pages, in plan order
     */
    public function __construct(
        public array $relations,
        public array $steps,
        public int $deduplicated,
        public int $waves,
        /** Relation values resolved without a request: root-satisfied, server-embedded or not applicable. */
        public int $skipped = 0,
    ) {}
}
