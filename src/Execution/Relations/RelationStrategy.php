<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

/**
 * How a relation is obtained. The planner has no per-family code: a family registers one
 * {@see RelationDefinition} per `*Data` case with one of these strategies.
 *
 * @internal
 */
interface RelationStrategy
{
    /** Relation requests this strategy makes per root entity before any continuation (0 for embeds). */
    public function initialRequestsPerEntity(): int;
}
