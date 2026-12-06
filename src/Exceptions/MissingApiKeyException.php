<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use LogicException;

/**
 * A keyed operation was called on a client that has no API key. Raised locally, before any I/O.
 */
final class MissingApiKeyException extends LogicException implements FurniException
{
    public static function forOperation(string $operation): self
    {
        return new self(sprintf(
            'The Furni.info operation "%s" requires an API key, but this client has none. '
            .'Create the client with Furni::client($apiKey). Keyless operations (health, changelog, '
            .'coverage and figures) work without one.',
            $operation,
        ));
    }
}
