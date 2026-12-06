<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Closure;
use Furni\Execution\Envelope;
use UnitEnum;

/**
 * One relation a family offers through `with()`: its key, how it is obtained, when it cannot apply
 * and when the root already is the relation.
 *
 * @internal
 */
final readonly class RelationDefinition
{
    /**
     * @param (Closure(object): ?string)|null            $notApplicable a reason when the contract says the relation cannot exist
     *                                                                  for this entity, decided only from fields on the root
     * @param array<string, Closure(object, Envelope): object> $satisfiedBy root operation id => the value, read from the root
     */
    public function __construct(
        public UnitEnum $key,
        public RelationStrategy $strategy,
        public ?Closure $notApplicable = null,
        public array $satisfiedBy = [],
        /** Only meaningful for one hotel: planning it without a hotel context is refused before any I/O. */
        public bool $requiresHotel = false,
    ) {}

    public function isSatisfiedBy(string $rootOperation): bool
    {
        return isset($this->satisfiedBy[$rootOperation]);
    }
}
