<?php

declare(strict_types=1);

namespace Furni\Results;

use ArrayAccess;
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
 * It is deliberately not an array: reading `$list[0]` (or writing or unsetting an offset) throws a
 * `LogicException` that says what to write instead (`first()`, iteration, `toArray()`); `isset($list[0])`
 * is simply false, so template engines that probe `ArrayAccess` before calling a method keep working.
 * `ArrayAccess` is implemented only for that message.
 *
 * @implements IteratorAggregate<int, T>
 * @implements ArrayAccess<int, mixed>
 */
readonly class ResultList extends Result implements ArrayAccess, Countable, IteratorAggregate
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

    /** A list has no offsets, so nothing is set: template engines (Twig) probe `isset($list[$name])` before calling a method, and that must not throw. */
    public function offsetExists(mixed $offset): bool
    {
        return false;
    }

    public function offsetGet(mixed $offset): mixed
    {
        throw self::notAnArray();
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw self::notAnArray();
    }

    public function offsetUnset(mixed $offset): void
    {
        throw self::notAnArray();
    }

    private static function notAnArray(): \LogicException
    {
        return new \LogicException('A result list is not an array and has no offsets. Use first() for the first item (null when empty), foreach to walk it, count() for its size, or toArray()[$i] for a position.');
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

    /** @return T|null the last element, or null for an empty list (no request is made). @since 1.0.0-beta.3 */
    public function last(): mixed
    {
        return $this->items === [] ? null : $this->items[array_key_last($this->items)];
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
