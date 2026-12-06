<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Closure;
use Furni\Execution\Envelope;
use Furni\Operations\Operation;

/**
 * One request per distinct entity (plan-deduplicated by canonical URL).
 *
 * @internal
 */
final readonly class PerEntityRequest implements RelationStrategy
{
    /**
     * @param Closure(object): array<string, string|int> $pathParams for one root entity
     * @param Closure(Envelope): object                   $hydrate    the relation value from its response
     * @param bool                                        $localized  whether the context's hotel applies
     */
    public function __construct(
        public Operation $operation,
        public Closure $pathParams,
        public Closure $hydrate,
        public bool $localized = true,
    ) {}

    public function initialRequestsPerEntity(): int
    {
        return 1;
    }
}
