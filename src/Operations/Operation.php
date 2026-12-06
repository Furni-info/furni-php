<?php

declare(strict_types=1);

namespace Furni\Operations;

/**
 * A descriptor of one Furni.info API operation: data only. Resources, the planner, the coverage
 * test against OpenAPI and the reference docs are all driven from these descriptors.
 *
 * @internal
 */
final readonly class Operation
{
    /** @var array<string, Param> */
    public array $params;

    /**
     * @param list<Param> $params
     */
    public function __construct(
        public string $id,
        public string $slice,
        public string $path,
        public bool $keyed,
        public HotelParam $hotel,
        array $params = [],
        public bool $list = false,
        public bool $paginated = false,
        public ?string $pagedField = null,
        public bool $noStore = false,
        /** A server-sent stream (`text/event-stream`, `x-furni-stream`): opened by a tail, never sent. */
        public bool $stream = false,
    ) {
        $indexed = [];
        foreach ($params as $param) {
            $indexed[$param->name] = $param;
        }
        $this->params = $indexed;
    }

    public function param(string $name): ?Param
    {
        return $this->params[$name] ?? null;
    }

    /** @return list<string> path parameter names, in template order */
    public function pathParams(): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $this->path, $m);

        return $m[1];
    }

    /** A regular expression matching concrete request paths for this operation. */
    public function pathPattern(): string
    {
        $quoted = preg_quote($this->path, '#');

        return '#^'.preg_replace('/\\\\\{[a-z_]+\\\\\}/', '[^/]+', $quoted).'$#';
    }
}
