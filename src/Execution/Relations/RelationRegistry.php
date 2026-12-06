<?php

declare(strict_types=1);

namespace Furni\Execution\Relations;

use Closure;
use InvalidArgumentException;
use UnitEnum;

/**
 * The relations one result family offers, keyed by its `*Data` enum case. Adding a relation is a
 * registry entry plus a wire model; the planner and enricher have no per-family code.
 *
 * @internal
 */
final readonly class RelationRegistry
{
    /** @var array<string, RelationDefinition> */
    private array $definitions;

    /**
     * @param list<RelationDefinition> $definitions
     * @param Closure(object): string  $entity      how messages name one root entity, e.g. "hotel nl"
     */
    public function __construct(array $definitions, public Closure $entity)
    {
        $map = [];
        foreach ($definitions as $definition) {
            $map[self::id($definition->key)] = $definition;
        }
        $this->definitions = $map;
    }

    public function get(UnitEnum $key): RelationDefinition
    {
        return $this->definitions[self::id($key)] ?? throw new InvalidArgumentException(sprintf('%s is not a relation of this query.', self::id($key)));
    }

    public function has(UnitEnum $key): bool
    {
        return isset($this->definitions[self::id($key)]);
    }

    private static function id(UnitEnum $key): string
    {
        return $key::class.'::'.$key->name;
    }
}
