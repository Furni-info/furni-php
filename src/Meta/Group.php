<?php

declare(strict_types=1);

namespace Furni\Meta;

use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;

/**
 * @internal
 */
final class Group
{
    public static function reader(mixed $value, string $path): Reader
    {
        return is_array($value) ? Reader::of($value, $path) : throw HydrationException::type($path, 'an object', $value);
    }
}
