<?php

declare(strict_types=1);

namespace Furni\Render;

use InvalidArgumentException;

/**
 * A guarded image URL read from a path and query string (an image proxy's request): only
 * `/render/{kind}/…` and `/badges/{code}/image` GET routes, relative to the API root, never a scheme,
 * a host, a `..` segment, an empty segment, an encoded slash or backslash, a control character or a
 * fragment. It always resolves against the API's own base URL, so it can never name another origin.
 *
 * @internal use {@see Render::fetchPath()}
 */
final readonly class PathImageUrl implements ImageUrl
{
    private const ROUTE = '#^/(?:render/(?:furni|avatar|user|clothing|outfit|part|room|hand-item)(?:/[A-Za-z0-9._~%*@!$\'(),;:=+-]+)*|badges/[A-Za-z0-9._~%*@!$\'(),;:=+-]+/image)$#';
    private const QUERY = '#^[A-Za-z0-9._~%!$\'()*+,;:=@/?&-]*$#';

    private string $url;

    public function __construct(string $baseUrl, string $pathAndQuery)
    {
        $parts = explode('?', $pathAndQuery, 2);
        $path = $parts[0];
        $query = $parts[1] ?? null;
        if (preg_match(self::ROUTE, $path) !== 1 || preg_match('#%(?:2f|5c)#i', $path) === 1 || array_intersect(['.', '..'], array_map('rawurldecode', explode('/', $path))) !== []) {
            throw new InvalidArgumentException('Not an image route: only `/render/{kind}/…` and `/badges/{code}/image` paths relative to the API root are fetched.');
        }
        if ($query !== null && ($query === '' || preg_match(self::QUERY, $query) !== 1 || preg_match('#%(?:00|0a|0d)#i', $query) === 1)) {
            throw new InvalidArgumentException('The query string of an image route holds only URL-safe characters and no fragment.');
        }
        $this->url = rtrim($baseUrl, '/').$path.($query === null ? '' : '?'.$query);
    }

    public function url(): string
    {
        return $this->url;
    }

    public function body(): ?string
    {
        return null;
    }

    public function __toString(): string
    {
        return $this->url;
    }
}
