<?php

declare(strict_types=1);

namespace Furni\Execution;

use Closure;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Support\Clock;
use Generator;

/**
 * Walks a cursor-paginated operation, one page at a time, only as items are consumed.
 *
 * - Every continuation replays the query exactly; only `cursor` and the derived `limit` change
 *   (the page fetcher builds each request from the same immutable spec).
 * - Page sizes: with a bound (`take(n)`, `first()`), `min(remaining, endpoint maximum)`; without
 *   one, the fixed size it was given.
 * - It stops when the bound is satisfied or `next_cursor` is null, never merely because a page
 *   was short or empty.
 * - A cursor that was already followed in this walk (a repeat or a cycle) is refused with an
 *   {@see UnexpectedResponseException} at the moment it would be followed, so nothing loops.
 * - Errors (an `InvalidCursorException` included) propagate as they are: no restart, no truncation.
 * - A page's relations (when requested) are completed by the page fetcher **before** any of its
 *   items is yielded, so a consumer that stops never causes more enrichment or another page.
 * - Every request is accounted as its own {@see ExecutionStep}; {@see report()} sums them so far.
 *
 * @template T
 *
 * @internal
 */
final class CursorWalk
{
    /** @var array<string, true> cursors already followed */
    private array $followed = [];

    /** @var list<ExecutionStep> */
    private array $steps = [];

    private ?Envelope $first = null;

    private ?Envelope $last = null;

    private int $delivered = 0;

    private int $pages = 0;

    private int $deduplicated = 0;

    private int $waves = 0;

    private int $skipped = 0;

    private readonly float $started;

    /**
     * @param Closure(?string, ?int, int): array{0: list<T>, 1: Envelope, 2: list<ExecutionStep>, 3: int, 4: int, 5?: int} $fetch
     *        one page (cursor, limit, page number) → items, root envelope, steps (the page and its relation
     *        work), plan-deduplicated requests, waves
     * @param int|null                                    $bound     at most this many items (null: all)
     * @param int|null                                    $pageLimit the page size without a bound (null: omit `limit`)
     * @param (Closure(\Throwable): ?ExecutionStep)|null  $failure   accounts for a page that failed
     */
    public function __construct(
        private readonly Closure $fetch,
        private readonly ?int $bound,
        private readonly ?int $pageLimit,
        private readonly int $maxLimit,
        private readonly Clock $clock,
        private ?string $cursor = null,
        private readonly ?Closure $failure = null,
        private readonly ?FanOut $fanOut = null,
    ) {
        $this->started = $clock->monotonic();
    }

    /** @return Generator<int, T> items in server order, keys 0, 1, 2… across pages */
    public function items(): Generator
    {
        while ($this->bound === null || $this->delivered < $this->bound) {
            $cursor = $this->cursor;
            if ($cursor !== null) {
                if (isset($this->followed[$cursor])) {
                    throw new UnexpectedResponseException(sprintf(
                        'Furni.info returned a next_cursor this walk had already followed (after %d page(s)); following it would repeat pages forever, so the walk stopped.',
                        $this->pages,
                    ), ($this->last ?? throw new \LogicException('A repeated cursor needs a previous page.'))->response);
                }
                $this->followed[$cursor] = true;
            }

            $limit = $this->bound === null ? $this->pageLimit : min($this->bound - $this->delivered, $this->maxLimit);
            try {
                $page = ($this->fetch)($cursor, $limit, $this->pages + 1);
                [$items, $envelope, $steps, $deduplicated, $waves] = $page;
                $this->skipped += $page[5] ?? 0;
            } catch (\Throwable $e) {
                // Propagated unchanged; the work it cost stays in the report.
                $failed = $this->failure === null ? null : ($this->failure)($e);
                if ($failed !== null) {
                    $this->steps[] = $failed;
                }

                throw $e;
            }
            $this->pages++;
            array_push($this->steps, ...$steps);
            $this->deduplicated += $deduplicated;
            $this->waves += $waves;
            $this->first ??= $envelope;
            $this->last = $envelope;
            $page = $envelope->meta->page ?? throw new UnexpectedResponseException('A paginated Furni.info response carried no meta.page, so the walk cannot continue.', $envelope->response);

            foreach ($items as $item) {
                if ($this->bound !== null && $this->delivered >= $this->bound) {
                    return;
                }
                yield $this->delivered++ => $item;
            }
            if ($page->nextCursor === null) {
                return;
            }
            $this->cursor = $page->nextCursor;
        }
    }

    /** The first page's envelope, once fetched. */
    public function first(): ?Envelope
    {
        return $this->first;
    }

    /** All work so far: pages, their relation work, cache hits, costs, attempts, fan-out. */
    public function report(): ExecutionReport
    {
        return ExecutionReport::fromSteps(
            $this->steps,
            ($this->clock->monotonic() - $this->started) * 1000,
            $this->waves,
            $this->deduplicated,
            $this->fanOut === null ? 0 : $this->fanOut->initial,
            $this->fanOut?->continuationPages() ?? 0,
            $this->fanOut?->running() ?? 0,
            $this->fanOut?->limit,
            $this->skipped,
        );
    }
}
