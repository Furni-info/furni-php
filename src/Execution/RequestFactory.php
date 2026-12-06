<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Http\PathEncoder;
use Furni\Http\QueryString;
use Furni\Http\Request;
use Furni\Operations\Operation;
use Furni\Operations\ParamSerializer;

/**
 * Builds the canonical request for an operation call: base URL + filled path template + canonical
 * query. The same logical call always produces the same URL, which the cache key and cursor
 * replay rely on.
 *
 * @internal
 */
final class RequestFactory
{
    public function __construct(private readonly string $baseUrl) {}

    /**
     * @param array<string, string|int> $pathParams
     * @param array<string, mixed>      $query      typed values; null means "not set"
     */
    public function build(Operation $operation, array $pathParams = [], array $query = []): Request
    {
        $path = PathEncoder::fill($operation->path, $pathParams);
        $queryString = QueryString::build(ParamSerializer::serialize($operation, $query));

        return new Request(
            method: 'GET',
            url: $this->baseUrl.$path.($queryString === '' ? '' : '?'.$queryString),
            operation: $operation->id,
            requiresKey: $operation->keyed,
        );
    }
}
