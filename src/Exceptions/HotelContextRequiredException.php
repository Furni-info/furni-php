<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use LogicException;

/**
 * The operation only has meaning for one hotel (e.g. resolving a hotel-numeric furni id), but the
 * query was built from the canonical context. Raised locally, before any I/O.
 */
final class HotelContextRequiredException extends LogicException implements FurniException
{
    public static function forOperation(string $operation, string $example): self
    {
        return new self(sprintf('The operation "%s" needs a hotel context, e.g. %s', $operation, $example));
    }
}
