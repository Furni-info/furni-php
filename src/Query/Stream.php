<?php

declare(strict_types=1);

namespace Furni\Query;

use Closure;
use Furni\Exceptions\StreamConsumedException;
use Furni\Execution\CursorWalk;
use Furni\Execution\ExecutionReport;
use Generator;
use IteratorAggregate;
use LogicException;

/**
 * Every item a paginated query describes, fetched page by page **as you iterate** — the SDK's one
 * lazily executing object. From `->stream()`.
 *
 * ```php
 * foreach ($client->meta()->changelog()->stream() as $entry) {
 *     if ($entry->date < $cutoff) {
 *         break;                        // no further page is requested
 *     }
 * }
 * ```
 *
 * - Creating a stream makes no request. The first page is requested when iteration starts, and each
 *   following page only when the previous one has been consumed; breaking out never fetches more.
 * - Pages use the endpoint's maximum page size, or the remaining count under `take(n)`.
 * - A stream is **single-use**: iterating it again, even after stopping early, throws
 *   {@see StreamConsumedException}. Queries are reusable, so start over with `$query->stream()`.
 * - Every page goes through the normal pipeline: cache, retries, the profile's wall budget (per
 *   page, as a stream has no natural end), rate-limit tracking and authentication.
 * - {@see execution()} reports the work done so far, during and after iteration.
 * - Failures propagate where they happen, an `InvalidCursorException` included: the SDK never
 *   restarts or skips. Items already yielded stay yielded.
 *
 * Streams hold the client, so they cannot be serialized or cloned.
 *
 * @template-covariant T
 *
 * @implements IteratorAggregate<int, T>
 */
final class Stream implements IteratorAggregate
{
    /** @var CursorWalk<T>|null */
    private ?CursorWalk $walk = null;

    /**
     * @internal
     *
     * @param Closure(): CursorWalk<T> $start
     */
    public function __construct(private readonly Closure $start) {}

    /** @return Generator<int, T> */
    public function getIterator(): Generator
    {
        if ($this->walk !== null) {
            throw new StreamConsumedException('This stream has already been iterated. Streams are single-use; call ->stream() on the query again to start over.');
        }
        $this->walk = ($this->start)();

        yield from $this->walk->items();
    }

    /**
     * What the stream has done so far: one step per page fetched, with network attempts, cache
     * hits and costs. Before iteration it is empty. Reading it never makes a request.
     */
    public function execution(): ExecutionReport
    {
        return $this->walk?->report() ?? ExecutionReport::fromSteps([], 0.0, 0);
    }

    /** Whether iteration has started (a started stream cannot be iterated again). */
    public function isStarted(): bool
    {
        return $this->walk !== null;
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('A stream holds the live client and cannot be serialized; collect the items you need instead.');
    }

    public function __clone()
    {
        throw new LogicException('A stream is a single pass and cannot be cloned; call ->stream() on the query again.');
    }
}
