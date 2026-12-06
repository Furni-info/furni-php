<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Operations\Operation;

/**
 * One request the planner intends to make: operation, path parameters and the final query (with
 * the context's hotel applied).
 */
final readonly class PlannedRequest
{
    /**
     * @param array<string, string|int> $pathParams
     * @param array<string, mixed>      $query
     */
    public function __construct(
        public Operation $operation,
        public array $pathParams,
        public array $query,
    ) {}
}
