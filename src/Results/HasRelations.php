<?php

declare(strict_types=1);

namespace Furni\Results;

use InvalidArgumentException;
use UnitEnum;

/**
 * Relation access on a result. Reading never makes a request.
 *
 * - `$result->presence` returns the loaded value, or throws the state's exception
 *   (`RelationNotLoadedException` with the fix in its message when it was never requested).
 * - `$result->presence ?? null` and `isset($result->presence)` never throw: true only when loaded.
 * - `$result->loaded(HotelData::Presence)` and `$result->relation(HotelData::Presence)` inspect.
 *
 * `__get`/`__isset` serve **only** the relation names the result declares ({@see relationKeys()});
 * any other name behaves as an undefined property.
 */
trait HasRelations
{
    /** @var array<string, Relation<object>> keyed by relation label, e.g. "HotelData::Presence" */
    private readonly array $relations;

    /**
     * The relation names this result declares, property name => relation key.
     *
     * @return array<string, UnitEnum>
     */
    abstract protected static function relationKeys(): array;

    /** Whether a relation was requested and loaded (no I/O). */
    public function loaded(UnitEnum $key): bool
    {
        return $this->relation($key)->isLoaded();
    }

    /**
     * The relation and its state (no I/O). A relation this result type does not declare is a
     * programming error.
     *
     * @return Relation<object>
     */
    public function relation(UnitEnum $key): Relation
    {
        if (! in_array($key, static::relationKeys(), true)) {
            throw new InvalidArgumentException(sprintf('%s has no relation %s.', static::class, Relation::label($key)));
        }

        return $this->relations[Relation::label($key)] ?? Relation::notRequested($key, $this->relationEntity());
    }

    public function __get(string $name): mixed
    {
        $key = static::relationKeys()[$name] ?? null;
        if ($key === null) {
            trigger_error(sprintf('Undefined property: %s::$%s', static::class, $name), E_USER_WARNING);

            return null;
        }

        return $this->relation($key)->value();
    }

    public function __isset(string $name): bool
    {
        $key = static::relationKeys()[$name] ?? null;

        return $key !== null && $this->relation($key)->isLoaded();
    }

    /**
     * @param list<Relation<object>> $relations
     *
     * @return array<string, Relation<object>>
     */
    protected static function indexRelations(array $relations): array
    {
        $out = [];
        foreach ($relations as $relation) {
            $out[Relation::label($relation->key)] = $relation;
        }

        return $out;
    }

    /** How messages name this entity, e.g. "hotel nl". */
    abstract protected function relationEntity(): string;
}
