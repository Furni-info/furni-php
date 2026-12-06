<?php

declare(strict_types=1);

namespace Furni\Query;

use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\SnapshotUnstableException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\CursorWalk;
use Furni\Execution\Envelope;
use Furni\Execution\ExecutionReport;
use Furni\Execution\ExecutionStep;
use Furni\Execution\Executor;
use Furni\Execution\FanOut;
use Furni\Execution\Plan;
use Furni\Execution\PlannedRequest;
use Furni\Execution\Planner;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Results\Market\BookSnapshot;
use Furni\Results\Page;
use Furni\Results\Relation;
use Furni\Results\ResultContext;
use Furni\Results\ResultList;
use Furni\Support\Deadline;
use InvalidArgumentException;
use LogicException;

/**
 * The mechanics shared by every cursor-paginated query. Concrete queries
 * choose which terminals they expose, so `list()` exists only on bounded ones — a type-level fact
 * autocomplete shows:
 *
 * | Terminal                 | Requests                                                   | Limit sent                          |
 * |--------------------------|------------------------------------------------------------|-------------------------------------|
 * | `page(limit:, cursor:)`  | exactly one                                                | as given; omitted when not given    |
 * | `stream()`               | one per page, only as items are consumed                   | the endpoint maximum (or remaining) |
 * | `take(n)->list()`        | as many as needed for `n` items; stops the moment it has them | `min(remaining, maximum)` per page |
 * | `first()`                | exactly one; an empty page with a next cursor is refused   | 1                                   |
 *
 * Each page is its own request through the full pipeline, built from the same immutable spec, so
 * a continuation differs from the first request only in `cursor` and the derived `limit`, and
 * keeps the context's hotel, profile and cache mode.
 *
 * Items are built in two stages: {@see row()} hydrates each entity's root from the page, and
 * {@see attach()} builds the result once its relations and the context it shares are known (the
 * page's for `page()`, `first()` and streams; the list's for `take(n)->list()`). Endpoints that
 * page a field of an object (`revisions`, `bundles`, a line's `items`) are read from that field.
 *
 * @template T
 */
abstract class PaginatedQuery extends Query
{
    /**
     * Hydrates the root of one item of a page (the wire model inside a result).
     */
    abstract protected function row(Reader $r): mixed;

    /** The endpoint's documented maximum page size. */
    final protected function maxLimit(): int
    {
        $limit = Operations::get($this->spec->operation)->param('limit');

        return $limit->max ?? throw new LogicException("{$this->spec->operation} has no documented limit.");
    }

    /** The spec bounded to `n` items, validated at the modifier (before any I/O). */
    final protected function bounded(int $n): QuerySpec
    {
        if ($n < 1) {
            throw new InvalidArgumentException(sprintf('take() needs a positive number of items; got %d. Omit take() (and use page() or stream()) to leave the query unbounded.', $n));
        }

        return $this->spec->withTake($n);
    }

    /**
     * Exactly one page.
     *
     * @return Page<T>
     */
    final protected function onePage(?int $limit, ?string $cursor): Page
    {
        $max = $this->maxLimit();
        if ($limit !== null && ($limit < 1 || $limit > $max)) {
            throw new InvalidArgumentException(sprintf('%s takes a page limit from 1 to %d; got %d.', $this->spec->operation, $max, $limit));
        }
        if ($cursor === '') {
            throw new InvalidArgumentException('An empty string is not a cursor. Pass null for the first page, or a nextCursor exactly as received.');
        }

        $plan = $this->compile(Terminal::Page, $limit);
        $plan->enforceFanOut();
        $fanOut = new FanOut($plan->fanOutLimit, $plan->initialFanOut);
        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        [$pairs, $envelope, $steps, $deduplicated, $waves, $skipped] = $this->fetch($cursor, $limit, $this->deadline(), Terminal::Page, $fanOut, 1);
        $page = $envelope->meta->page ?? throw new UnexpectedResponseException('A paginated Furni.info response carried no meta.page.', $envelope->response);
        $report = ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $waves, $deduplicated, $plan->initialFanOut, $fanOut->continuationPages(), $fanOut->running(), $plan->fanOutLimit, $skipped);
        $context = new ResultContext($envelope->meta, $envelope->response, $report);

        return new Page($this->finalize($pairs, $context), $context, $page->nextCursor, $page->total);
    }

    /**
     * Every item (or the first `take` items), lazily. Creating the stream makes no request.
     *
     * @return Stream<T>
     */
    final protected function lazily(): Stream
    {
        // Phase A at the terminal, before any I/O: an unbounded stream with request-backed
        // relations needs withoutFanOutLimit(); embeds and plain streams are always allowed.
        $plan = $this->compile(Terminal::Stream, $this->maxLimit());
        $plan->enforceFanOut();

        return new Stream(function () use ($plan): CursorWalk {
            $fanOut = new FanOut($plan->fanOutLimit, $plan->initialFanOut);
            $clock = $this->context->runtime->clock;

            return new CursorWalk(
                function (?string $cursor, ?int $limit, int $number) use ($fanOut, $clock, $plan): array {
                    $started = $clock->monotonic();
                    $page = $this->fetch($cursor, $limit, $this->deadline(), Terminal::Stream, $fanOut, $number);
                    [$pairs, $envelope, $steps, $deduplicated, $waves, $skipped] = $page;
                    // A streamed item shares its own page's context: a stream has no single response.
                    $report = ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $waves, $deduplicated, $plan->initialFanOut, $fanOut->continuationPages(), $fanOut->running(), $plan->fanOutLimit, $skipped);
                    $page[0] = $this->finalize($pairs, new ResultContext($envelope->meta, $envelope->response, $report));

                    return $page;
                },
                $this->spec->take,
                $this->maxLimit(),
                $this->maxLimit(),
                $clock,
                null,
                $this->accountFailure(...),
                $fanOut,
            );
        });
    }

    /**
     * The first `take` items, eagerly, within one wall budget. Its `meta()` and `response()` are the
     * first page's; `execution()` accounts for every page.
     *
     * @return ResultList<T>
     */
    final protected function eagerly(): ResultList
    {
        $bound = $this->spec->take ?? throw new LogicException('list() is only offered on bounded queries.');
        $plan = $this->compile(Terminal::List, min($bound, $this->maxLimit()));
        $plan->enforceFanOut();
        $fanOut = new FanOut($plan->fanOutLimit, $plan->initialFanOut);
        $deadline = $this->deadline();
        $walk = new CursorWalk(
            fn(?string $cursor, ?int $limit, int $number): array => $this->fetch($cursor, $limit, $deadline, Terminal::List, $fanOut, $number),
            $bound,
            null,
            $this->maxLimit(),
            $this->context->runtime->clock,
            null,
            $this->accountFailure(...),
            $fanOut,
        );
        /** @var list<array{0: mixed, 1: list<Relation<object>>}> $pairs */
        $pairs = iterator_to_array($walk->items(), false);
        $first = $walk->first() ?? throw new LogicException('A bounded walk always fetches a page.');
        $context = new ResultContext($first->meta, $first->response, $walk->report());

        return new ResultList($this->finalize($pairs, $context), $context);
    }

    /**
     * The first item, or null: exactly one logical request with `limit=1` (cached and retried like
     * any request). An empty page that still has a next cursor cannot answer "which item is first"
     * without another page, so it is refused rather than followed: that is the SDK's execution
     * boundary for `first()`, not a claim that the server broke its contract.
     *
     * @return T|null
     */
    final protected function firstItem(): mixed
    {
        $plan = $this->compile(Terminal::First, 1);
        $plan->enforceFanOut();
        $fanOut = new FanOut($plan->fanOutLimit, $plan->initialFanOut);
        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        [$pairs, $envelope, $steps, $deduplicated, $waves, $skipped] = $this->fetch(null, 1, $this->deadline(), Terminal::First, $fanOut, 1);
        $page = $envelope->meta->page ?? throw new UnexpectedResponseException('A paginated Furni.info response carried no meta.page.', $envelope->response);
        if ($pairs !== []) {
            $report = ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $waves, $deduplicated, $plan->initialFanOut, $fanOut->continuationPages(), $fanOut->running(), $plan->fanOutLimit, $skipped);

            return $this->finalize([$pairs[0]], new ResultContext($envelope->meta, $envelope->response, $report))[0];
        }
        if ($page->nextCursor === null) {
            return null;
        }

        throw new UnexpectedResponseException(
            'first() made its one request (limit=1) and received an empty page that still has a next cursor, so '
            .'determining the first item would require another page; first() never follows a cursor. Use '
            .'take(1)->list() or stream() when you want the SDK to continue past empty pages.',
            $envelope->response,
        );
    }

    /**
     * Every page of a paged-object endpoint, as one value (`get()` on `revisions()` and `bundles()`):
     * one terminal, one wall budget, the maximum page size, cursors followed until `next_cursor`
     * is null. A page that serves no data fails the terminal with `DataUnavailableException`; the
     * pages before it are never returned as if they were the whole value.
     *
     * With `$missingIsNull` (a `find()`), only a 404 on the **first page** means "there is none"
     * and returns null. A failure on any continuation page, a 404 included, is an incomplete
     * retrieval and propagates with its response.
     *
     * @template V
     *
     * @param \Closure(non-empty-list<Reader>, ResultContext): V $build the value from every page's `data`, in order
     *
     * @return ($missingIsNull is true ? V|null : V)
     */
    final protected function completely(\Closure $build, bool $missingIsNull = false): mixed
    {
        $deadline = $this->deadline();
        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        $max = $this->maxLimit();
        $root = $this->compile(Terminal::Get, $max)->root;
        $pages = [];
        $steps = [];
        $followed = [];
        $cursor = null;
        do {
            if ($cursor !== null) {
                if (isset($followed[$cursor])) {
                    throw new UnexpectedResponseException('Furni.info returned a next_cursor this walk had already followed; the walk stopped instead of repeating pages.', end($pages) === false ? throw new LogicException('no page') : end($pages)->response);
                }
                $followed[$cursor] = true;
            }
            $request = $cursor === null ? $root : new PlannedRequest($root->operation, $root->pathParams, [...$root->query, 'cursor' => $cursor]);
            try {
                [$envelope, $step] = Executor::request($this->context, $request, $deadline);
            } catch (\Throwable $e) {
                if ($missingIsNull && $cursor === null && $e instanceof NotFoundException) {
                    return null;                                   // the first page: there is none
                }
                $failed = $this->accountFailure($e);
                if ($failed !== null) {
                    $steps[] = $failed;
                }

                throw $e;
            }
            $steps[] = $step->withRole($pages === [] ? 'root' : 'root page '.(count($pages) + 1));
            $pages[] = $envelope;
            if ($envelope->data === null) {
                $availability = $envelope->meta->availability;

                throw new DataUnavailableException(sprintf(
                    'Furni.info served no data for %s%s (%s%s), so the complete value was not assembled.',
                    count($pages) === 1 ? 'the first page' : 'page '.count($pages),
                    count($pages) === 1 ? '' : ' of the walk',
                    $availability->state->value ?: 'unrecognized',
                    $availability->reason === null ? '' : ": {$availability->reason}",
                ), $availability, $envelope->response);
            }
            $cursor = ($envelope->meta->page ?? throw new UnexpectedResponseException('A page carried no meta.page, so the SDK cannot tell whether the value is complete.', $envelope->response))->nextCursor;
        } while ($cursor !== null);

        $first = $pages[0];
        $dispatched = count(array_filter($steps, static fn(ExecutionStep $s): bool => $s->dispatched() > 0));
        $context = new ResultContext($first->meta, $first->response, ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $dispatched));
        try {
            // A known-empty page may be `{}`, which decodes to an empty array.
            $readers = array_map(static fn(Envelope $e): Reader => is_array($e->data) && (! array_is_list($e->data) || self::knownEmptyObject($e)) ? Reader::of($e->data, 'data') : throw new UnexpectedResponseException('Expected an object in `data`.', $e->response), $pages);

            return $build($readers, $context);
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $first->response, $e);
        }
    }

    /**
     * Every page of a list endpoint at the maximum size, in order, as pages: each keeps its own
     * `meta()` (so a walk can compare their freshness), and the report covers them all. Pages are
     * sequential (each cursor comes from the page before) under `$deadline`, which a caller that
     * restarts walks shares across them. A page that serves no data throws
     * `DataUnavailableException`; a cursor already followed is refused.
     *
     * @return array{0: non-empty-list<Page<T>>, 1: list<ExecutionStep>}
     */
    final protected function everyPage(Deadline $deadline): array
    {
        $clock = $this->context->runtime->clock;
        $max = $this->maxLimit();
        $pages = [];
        $steps = [];
        $followed = [];
        $cursor = null;
        $fanOut = new FanOut(null, 0);
        do {
            if ($cursor !== null) {
                if (isset($followed[$cursor])) {
                    throw new UnexpectedResponseException('Furni.info returned a next_cursor this walk had already followed; the walk stopped instead of repeating pages.', $pages[count($pages) - 1]->response());
                }
                $followed[$cursor] = true;
            }
            $started = $clock->monotonic();
            try {
                [$pairs, $envelope, $pageSteps, $deduplicated, $waves, $skipped] = $this->fetch($cursor, $max, $deadline, Terminal::Stream, $fanOut, count($pages) + 1);
            } catch (\Throwable $e) {
                $failed = $this->accountFailure($e);
                if ($failed !== null) {
                    $steps[] = $failed;
                }
                throw $e;
            }
            $steps = [...$steps, ...$pageSteps];
            $page = $envelope->meta->page ?? throw new UnexpectedResponseException('A paginated Furni.info response carried no meta.page.', $envelope->response);
            $context = new ResultContext($envelope->meta, $envelope->response, ExecutionReport::fromSteps($pageSteps, ($clock->monotonic() - $started) * 1000, $waves, $deduplicated, skipped: $skipped));
            $pages[] = new Page($this->finalize($pairs, $context), $context, $page->nextCursor, $page->total);
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        return [$pages, $steps];
    }

    /**
     * Every page, as {@see everyPage()}, under a fresh wall budget, with the context a walk result
     * carries: the first page's meta and response, and a report over every page.
     *
     * @return array{0: non-empty-list<Page<T>>, 1: ResultContext}
     */
    final protected function walkAll(): array
    {
        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        [$pages, $steps] = $this->everyPage($this->deadline());
        $dispatched = count(array_filter($steps, static fn(ExecutionStep $s): bool => $s->dispatched() > 0));

        return [$pages, new ResultContext($pages[0]->meta(), $pages[0]->response(), ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $dispatched))];
    }

    /**
     * Every page from one serving generation: walks the collection, and when its
     * pages disagree on `meta.freshness.as_of` walks it again, up to `$maxRestarts` times, under
     * one wall budget. Only for collections whose `as_of` is a sweep (it moves every few minutes).
     *
     * @return BookSnapshot<T>
     *
     * @throws SnapshotUnstableException when every walk spanned an `as_of` change
     */
    final protected function consistently(int $maxRestarts): BookSnapshot
    {
        if ($maxRestarts < 0) {
            throw new InvalidArgumentException(sprintf('snapshot() takes zero or more restarts; got %d.', $maxRestarts));
        }
        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        $deadline = $this->deadline();
        $steps = [];
        $stamps = [];
        for ($walk = 0; ; ++$walk) {
            [$pages, $walkSteps] = $this->everyPage($deadline);
            $steps = [...$steps, ...$walkSteps];
            $asOfs = array_map(static fn(Page $p): \DateTimeImmutable => $p->meta()->freshness->asOf, $pages);
            $stamps[] = $asOfs;
            if (count(array_unique(array_map(static fn(\DateTimeImmutable $t): int => $t->getTimestamp(), $asOfs))) === 1) {
                break;
            }
            if ($walk >= $maxRestarts) {
                throw new SnapshotUnstableException(sprintf('%s moved to a new sweep during each of %d walk(s), so no consistent set was assembled.', $this->spec->operation, $walk + 1), $walk, $stamps);
            }
        }
        $dispatched = count(array_filter($steps, static fn(ExecutionStep $s): bool => $s->dispatched() > 0));
        $context = new ResultContext($pages[0]->meta(), $pages[0]->response(), ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $dispatched));
        $items = array_merge(...array_map(static fn(Page $p): array => $p->toArray(), $pages));
        $complete = array_filter($pages, static fn(Page $p): bool => ! $p->meta()->availability->complete) === [];

        return new BookSnapshot($items, $context, $asOfs[0], $walk, count($pages), $complete);
    }

    protected function defaultTerminal(): Terminal
    {
        return $this->spec->take === null ? Terminal::Stream : Terminal::List;
    }

    protected function defaultLimit(): ?int
    {
        return $this->spec->take === null ? $this->maxLimit() : min($this->spec->take, $this->maxLimit());
    }

    private function accountFailure(\Throwable $e): ?ExecutionStep
    {
        return Executor::failedStep($this->spec->operation, $e);
    }

    private function deadline(): Deadline
    {
        return $this->context->runtime->deadline($this->context->profile());
    }

    /**
     * The result for one root with its relations, sharing `$context`. Queries that offer `with()`
     * or build aggregates override it; the default is the root itself (and refuses relations).
     *
     * @param list<Relation<object>> $relations
     *
     * @return T
     */
    protected function attach(mixed $root, array $relations, ResultContext $context): mixed
    {
        if ($relations !== []) {
            throw new LogicException(static::class.' does not support relations.');
        }

        /** @var T */
        return $root;
    }

    /**
     * The entity relation strategies read from a root (the wire model itself by default).
     */
    protected function rootOf(mixed $root): object
    {
        return is_object($root) ? $root : throw new LogicException('Relation roots are objects.');
    }

    /**
     * @param list<array{0: mixed, 1: list<Relation<object>>}> $pairs
     *
     * @return list<T>
     */
    private function finalize(array $pairs, ResultContext $context): array
    {
        return array_map(fn(array $pair): mixed => $this->attach($pair[0], $pair[1], $context), $pairs);
    }

    private function compile(Terminal $terminal, ?int $limit): Plan
    {
        return Planner::compile($this->context, $this->spec, $terminal, $limit, static::relationRegistry(), $this->rootMax());
    }

    /**
     * The roots on a page: `data` itself, or the operation's paged field of a `data` object.
     *
     * @return list<mixed>
     */
    private function roots(Envelope $envelope): array
    {
        $field = Operations::get($this->spec->operation)->pagedField;
        if ($field === null) {
            return self::rows($envelope, $this->row(...));
        }
        $data = $envelope->data;
        if ($data === null) {
            throw new DataUnavailableException(sprintf('Furni.info served no data (%s%s).', $envelope->meta->availability->state->value ?: 'unrecognized', $envelope->meta->availability->reason === null ? '' : ": {$envelope->meta->availability->reason}"), $envelope->meta->availability, $envelope->response);
        }
        if (self::knownEmptyObject($envelope)) {
            return []; // `{}` under known_empty, a paged object with no rows (no-progress)
        }
        if (! is_array($data) || array_is_list($data)) {
            throw new UnexpectedResponseException('Expected an object in `data`.', $envelope->response);
        }

        try {
            return Reader::of($data, 'data')->listOf($field, $this->row(...));
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $envelope->response, $e);
        }
    }

    /**
     * One page: the plan's request for this terminal and limit (embeds folded in), plus the cursor
     * when continuing; then the page's relation work, completed before the page is returned.
     * A root served fresh from the cache is not a network wave.
     *
     * @return array{0: list<array{0: mixed, 1: list<Relation<object>>}>, 1: Envelope, 2: list<ExecutionStep>, 3: int, 4: int, 5: int}
     */
    private function fetch(?string $cursor, ?int $limit, Deadline $deadline, Terminal $terminal, FanOut $fanOut, int $number): array
    {
        $plan = $this->compile($terminal, $limit);
        $root = $plan->root;
        $request = $cursor === null ? $root : new PlannedRequest($root->operation, $root->pathParams, [...$root->query, 'cursor' => $cursor]);
        [$envelope, $step] = Executor::request($this->context, $request, $deadline);
        $items = $this->roots($envelope);
        $step = $step->withRole($number === 1 ? 'root' : "root page {$number}");
        $rootWave = $step->dispatched() > 0 ? 1 : 0;
        if ($this->spec->relations === []) {
            return [array_map(static fn(mixed $item): array => [$item, []], $items), $envelope, [$step], 0, $rootWave, 0];
        }

        [$enrichment] = $this->enrich($plan, array_map($this->rootOf(...), $items), $envelope, $deadline, $fanOut);
        $pairs = [];
        foreach ($items as $i => $item) {
            $pairs[] = [$item, $enrichment->relations[$i]];
        }

        return [$pairs, $envelope, [$step, ...$enrichment->steps], $enrichment->deduplicated, $rootWave + $enrichment->waves, $enrichment->skipped];
    }
}
