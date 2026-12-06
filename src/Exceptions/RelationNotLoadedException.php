<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Results\Relation;
use LogicException;
use UnitEnum;

/**
 * A template read a relation the query never asked for. The fix is in the message:
 *
 * ```text
 * Presence was not loaded for hotel nl. Add HotelData::Presence to ->with(...) on the query that produced this result.
 * ```
 *
 * To render a relation only when present, use `$result->loaded(HotelData::Presence)` or
 * `$result->presence ?? null` (never throws).
 */
final class RelationNotLoadedException extends LogicException implements FurniException
{
    public static function for(UnitEnum $key, string $entity): self
    {
        return new self(sprintf(
            '%s was not loaded for %s. Add %s to ->with(...) on the query that produced this result.',
            $key->name,
            $entity,
            Relation::label($key),
        ));
    }
}
