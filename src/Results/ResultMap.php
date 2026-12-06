<?php

declare(strict_types=1);

namespace Furni\Results;

use ArrayIterator;
use Countable;
use Furni\Execution\ExecutionReport;
use IteratorAggregate;
use Traversable;

/**
 * The results of a multi-get (`getMany()`, `findMany()`), keyed by the requested id: pure data,
 * iterable in request order, never any I/O.
 *
 * ```php
 * $items = $client->hotel(Hotel::NL)->furni()->findMany(['throne', 'rare_dragonlamp*3', 'throne']);
 * $items->get('throne')?->name;     // array access, not a request
 * $items->has('gone_item');         // false: it was requested and not found (findMany)
 * ```
 *
 * Duplicate ids are requested once and appear once. `findMany()` maps an id whose root was not
 * found to null; `getMany()` never holds nulls (it throws instead). There is no map-level `meta()`
 * or `response()`: every item was its own request and carries its own; `execution()` accounts
 * for all of them.
 *
 * @template T
 *
 * @implements IteratorAggregate<string, T|null>
 */
final readonly class ResultMap implements Countable, IteratorAggregate
{
    /**
     * @param array<string, T|null> $items requested id => result, in request order
     */
    public function __construct(
        private array $items,
        private ExecutionReport $execution,
    ) {}

    /** @return T|null the result for an id, or null when it was not found or not requested */
    public function get(string $id): mixed
    {
        return $this->items[$id] ?? null;
    }

    /** Whether a result was found for this id. */
    public function has(string $id): bool
    {
        return isset($this->items[$id]);
    }

    /** @return list<string> the distinct ids requested, in order */
    public function keys(): array
    {
        return array_map('strval', array_keys($this->items));
    }

    /** @return list<string> requested ids whose root was not found (findMany) */
    public function missing(): array
    {
        return array_map('strval', array_keys(array_filter($this->items, static fn(mixed $v): bool => $v === null)));
    }

    /** @return Traversable<string, T|null> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    /** The number of distinct ids requested. */
    public function count(): int
    {
        return count($this->items);
    }

    /** @return array<string, T|null> */
    public function toArray(): array
    {
        return $this->items;
    }

    public function execution(): ExecutionReport
    {
        return $this->execution;
    }
}
