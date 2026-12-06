<?php

declare(strict_types=1);

namespace Furni;

use ArrayAccess;
use ArrayIterator;
use Countable;
use Furni\Execution\ExecutionReport;
use IteratorAggregate;
use LogicException;
use Traversable;

/**
 * What `$client->concurrently(...)` returns: each task's result, **in the order the tasks were
 * given** (however the requests completed), readable like a list:
 *
 * ```php
 * [$health, $hotels] = $client->concurrently(
 *     fn() => $client->meta()->health()->get(),
 *     fn() => $client->hotels()->with(HotelData::Presence)->list(),
 * );
 * ```
 *
 * {@see execution()} is the batch report: every task's steps, with a physical request shared by
 * several tasks (in-flight coalescing) counted once. {@see dispatches()} is the number of
 * physical transport dispatches made while the batch ran. Pure data; no I/O.
 *
 * @template T
 *
 * @implements ArrayAccess<int, T>
 * @implements IteratorAggregate<int, T>
 */
final readonly class ConcurrentResults implements ArrayAccess, Countable, IteratorAggregate
{
    /**
     * @internal
     *
     * @param list<T> $results
     */
    public function __construct(
        private array $results,
        private ExecutionReport $report,
        private int $dispatches,
    ) {}

    /** @return list<T> */
    public function toArray(): array
    {
        return $this->results;
    }

    /**
     * One task's result as the type you expect: PHPStan sees `$results[0]` as the union of every
     * task's return type, this narrows it, and checks it at run time.
     *
     * ```php
     * $results = $client->concurrently(fn() => $nl->users()->item($id)->get(), fn() => $nl->users()->item($id)->badges()->page());
     * $profile = $results->get(0, UserProfile::class);    // UserProfile, not UserProfile|Page<UserBadge>
     * ```
     *
     * From `concurrentlySettled()`, a task whose result is its `FurniException` rethrows that
     * exception here; check `$results[$i] instanceof FurniException` first to render it instead.
     *
     * @template R of object
     *
     * @param class-string<R> $class
     *
     * @return R
     *
     * @throws \UnexpectedValueException when the result is of another type
     */
    public function get(int $index, string $class): object
    {
        $result = $this->offsetGet($index);
        if ($result instanceof $class) {
            return $result;
        }
        if ($result instanceof Exceptions\FurniException) {
            throw $result;
        }

        throw new \UnexpectedValueException(sprintf('Task %d returned %s, not %s.', $index, get_debug_type($result), $class));
    }

    /** The batch report (steps of every task that returned an SDK result, in task order). */
    public function execution(): ExecutionReport
    {
        return $this->report;
    }

    /** Physical transport dispatches made while the batch ran (retries included). */
    public function dispatches(): int
    {
        return $this->dispatches;
    }

    public function count(): int
    {
        return count($this->results);
    }

    /** @return Traversable<int, T> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->results);
    }

    public function offsetExists(mixed $offset): bool
    {
        return is_int($offset) && array_key_exists($offset, $this->results);
    }

    /** @return T */
    public function offsetGet(mixed $offset): mixed
    {
        if (! is_int($offset) || ! array_key_exists($offset, $this->results)) {
            throw new \OutOfBoundsException(sprintf('There is no task result %s.', var_export($offset, true)));
        }

        return $this->results[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('Concurrent results are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('Concurrent results are read-only.');
    }
}
