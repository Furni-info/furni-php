<?php

declare(strict_types=1);

namespace Furni\Query;

use UnitEnum;

/**
 * Everything a query describes, as plain data: the operation, path parameters, filters, sort,
 * `take`, requested relations and execution options. Immutable; every modifier returns a copy.
 *
 * Built now with room for later milestones (relations and fan-out options are carried but only
 * consumed by the planner), so query types never need redesigning.
 *
 * @internal
 */
final readonly class QuerySpec
{
    /**
     * @param array<string, string|int> $pathParams
     * @param array<string, mixed>      $filters    wire parameter name => typed value (null = not set)
     * @param list<UnitEnum>            $relations  requested `*Data` enum cases, in declaration order
     * @param int|false|null            $fanOutLimit null: client default; false: unlimited
     */
    public function __construct(
        public string $operation,
        public array $pathParams = [],
        public array $filters = [],
        public ?string $sort = null,
        public ?int $take = null,
        public array $relations = [],
        public int|false|null $fanOutLimit = null,
        public bool $partial = false,
    ) {}

    /** @param array<string, mixed> $filters merged over the current ones; null values are ignored */
    public function withFilters(array $filters): self
    {
        $merged = $this->filters;
        foreach ($filters as $name => $value) {
            if ($value !== null) {
                $merged[$name] = $value;
            }
        }

        return new self($this->operation, $this->pathParams, $merged, $this->sort, $this->take, $this->relations, $this->fanOutLimit, $this->partial);
    }

    /**
     * A copy without the named filters (for a modifier that replaces another, as `period()` and
     * `between()` do).
     *
     * @param list<string> $names
     */
    public function withoutFilters(array $names): self
    {
        return new self($this->operation, $this->pathParams, array_diff_key($this->filters, array_flip($names)), $this->sort, $this->take, $this->relations, $this->fanOutLimit, $this->partial);
    }

    public function withSort(?string $sort): self
    {
        return new self($this->operation, $this->pathParams, $this->filters, $sort, $this->take, $this->relations, $this->fanOutLimit, $this->partial);
    }

    public function withTake(?int $take): self
    {
        return new self($this->operation, $this->pathParams, $this->filters, $this->sort, $take, $this->relations, $this->fanOutLimit, $this->partial);
    }

    /** @param list<UnitEnum> $relations added as a set union, keeping first-declared order */
    public function withRelations(array $relations): self
    {
        $all = $this->relations;
        foreach ($relations as $relation) {
            if (! in_array($relation, $all, true)) {
                $all[] = $relation;
            }
        }

        return new self($this->operation, $this->pathParams, $this->filters, $this->sort, $this->take, $all, $this->fanOutLimit, $this->partial);
    }

    public function withFanOutLimit(int|false|null $limit): self
    {
        return new self($this->operation, $this->pathParams, $this->filters, $this->sort, $this->take, $this->relations, $limit, $this->partial);
    }

    public function withPartial(bool $partial): self
    {
        return new self($this->operation, $this->pathParams, $this->filters, $this->sort, $this->take, $this->relations, $this->fanOutLimit, $partial);
    }
}
