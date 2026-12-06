<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Closure;
use Furni\Execution\Envelope;
use Furni\Results\Relation;

/**
 * The relation is embedded by the server in the root response: its name is added
 * to the root's `include` parameter and each entity's relation is read from its field group.
 * Zero extra requests; zero fan-out.
 *
 * @internal
 */
final readonly class ServerEmbed implements RelationStrategy
{
    /**
     * @param Closure(object, Envelope): Relation<object> $extract the relation for one root entity
     */
    public function __construct(
        public string $param,
        public string $value,
        public Closure $extract,
    ) {}

    public function initialRequestsPerEntity(): int
    {
        return 0;
    }
}
