<?php

declare(strict_types=1);

namespace Furni\Hydration;

use RuntimeException;

/**
 * A response did not match the shape the contract promises (a required field missing, or of the
 * wrong type). The executor converts it into an UnexpectedResponseException carrying the response.
 *
 * @internal
 */
final class HydrationException extends RuntimeException
{
    public static function missing(string $path): self
    {
        return new self(sprintf('The response is missing the required field "%s" (absent or null).', $path));
    }

    public static function type(string $path, string $expected, mixed $actual): self
    {
        return new self(sprintf('The response field "%s" should be %s, got %s.', $path, $expected, get_debug_type($actual)));
    }
}
