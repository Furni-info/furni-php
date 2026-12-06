<?php

declare(strict_types=1);

namespace Furni\Results;

use ArrayIterator;
use Countable;
use Furni\Enums\AvailabilityState;
use Furni\Enums\Emptiness;
use IteratorAggregate;
use Traversable;

/**
 * The results of a bounded query, fetched eagerly: iterable, countable, pure data. Collection
 * methods (`first()`, `map()`…) read elements; unlike a query's terminals they never make requests.
 *
 * @template-covariant T
 *
 * @implements IteratorAggregate<int, T>
 */
readonly class ResultList extends Result implements Countable, IteratorAggregate
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        private array $items,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @return Traversable<int, T> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * What an empty list means: null when it is not empty. `KnownEmpty` only when the server said
     * so (`known_empty`); every other empty answer is `Indeterminate`, so a hidden friend list or a
     * partial member list is never read as "none".
     *
     * ```php
     * $friends = $user->friends()->page();
     * match ($friends->emptiness()) {
     *     null => render($friends),
     *     Emptiness::KnownEmpty => 'No friends',
     *     Emptiness::Indeterminate => 'Friend list hidden or not known',
     * };
     * ```
     */
    public function emptiness(): ?Emptiness
    {
        if ($this->items !== []) {
            return null;
        }
        $availability = $this->meta()->availability;

        return $availability->state === AvailabilityState::KnownEmpty && $availability->complete ? Emptiness::KnownEmpty : Emptiness::Indeterminate;
    }

    /** @return T|null the first element, or null for an empty list (no request is made) */
    public function first(): mixed
    {
        return $this->items[0] ?? null;
    }

    /** @return list<T> */
    public function toArray(): array
    {
        return $this->items;
    }

    /**
     * @template R
     *
     * @param callable(T): R $fn
     *
     * @return list<R>
     */
    public function map(callable $fn): array
    {
        return array_map($fn, $this->items);
    }
}
