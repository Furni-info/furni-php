<?php

declare(strict_types=1);

namespace Furni\Http;

use InvalidArgumentException;

/**
 * Fills a path template such as `/furni/{cn}/revisions/{rev}`, percent-encoding each value as one
 * path segment. A classname's stack marker `*` becomes `%2A`.
 *
 * @internal
 */
final class PathEncoder
{
    /**
     * @param array<string, string|int> $params
     */
    public static function fill(string $template, array $params): string
    {
        $path = preg_replace_callback('/\{([a-z_]+)\}/', static function (array $m) use ($params, $template): string {
            $name = $m[1];
            if (! array_key_exists($name, $params)) {
                throw new InvalidArgumentException(sprintf('Missing path parameter "%s" for %s.', $name, $template));
            }
            $value = (string) $params[$name];
            if ($value === '') {
                throw new InvalidArgumentException(sprintf('Path parameter "%s" must not be empty.', $name));
            }

            return rawurlencode($value);
        }, $template);

        return (string) $path;
    }

    /**
     * Normalizes a caller-supplied path (the raw escape hatch): every segment is decoded, then
     * re-encoded, so `rare_dragonlamp*3` and `rare_dragonlamp%2A3` become the same request.
     */
    public static function normalize(string $path): string
    {
        $segments = explode('/', $path);

        return implode('/', array_map(static fn(string $s): string => rawurlencode(rawurldecode($s)), $segments));
    }
}
