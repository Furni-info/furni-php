<?php

declare(strict_types=1);

namespace Furni\Query;

use Furni\Context\QueryContext;
use Furni\Exceptions\DataUnavailableException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\Enricher;
use Furni\Execution\Enrichment;
use Furni\Execution\Envelope;
use Furni\Execution\ExecutionReport;
use Furni\Execution\Executor;
use Furni\Execution\FanOut;
use Furni\Execution\Outcome;
use Furni\Execution\Plan;
use Furni\Execution\Planner;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Hydration\HydrationException;
use Furni\Hydration\Reader;
use Furni\Operations\Operations;
use Furni\Operations\ParamSerializer;
use Furni\Results\ResultContext;

/**
 * The base of every query: an immutable description (context + spec). Building, copying and
 * inspecting a query never performs I/O; only its terminal methods do.
 *
 * Queries hold the client runtime, so they are not serializable: store results instead.
 */
abstract class Query
{
    /** @internal */
    final public function __construct(
        protected readonly QueryContext $context,
        protected readonly QuerySpec $spec,
    ) {}

    /** What a terminal would do, compiled without any I/O. */
    public function plan(): Plan
    {
        return Planner::compile($this->context, $this->spec, $this->defaultTerminal(), $this->defaultLimit(), static::relationRegistry(), $this->rootMax());
    }

    /**
     * What a terminal would cost, estimated without any I/O: `min` is 0 when
     * every request could be a fresh cache hit; `basis` says whether costs are learned or default.
     */
    public function estimatedCost(): \Furni\Execution\CostEstimate
    {
        return $this->plan()->estimatedCost();
    }

    /** The family's relations, for queries that offer `with()`; null otherwise. */
    protected static function relationRegistry(): ?RelationRegistry
    {
        return null;
    }

    /**
     * A copy requesting more relations (set union), validated at the modifier.
     *
     * @param list<\UnitEnum> $keys
     */
    protected function withRelationKeys(array $keys): static
    {
        $registry = static::relationRegistry() ?? throw new \LogicException(static::class.' has no relations.');
        foreach ($keys as $key) {
            if (! $registry->has($key)) {
                throw new \InvalidArgumentException(sprintf('%s cannot be attached to %s.', \Furni\Results\Relation::label($key), static::class));
            }
        }

        return $this->withSpec($this->spec->withRelations($keys));
    }

    /** The root's maximum cardinality when the operation fixes it (e.g. the nine hotels); null otherwise. */
    protected function rootMax(): ?int
    {
        return null;
    }

    /**
     * Root first, then relations: compiles the plan, refuses an excessive initial
     * fan-out before any I/O, resolves the root, and only after it succeeded expands, deduplicates
     * and schedules relation work. One wall budget covers the whole terminal.
     *
     * @template R of object
     *
     * @param \Closure(Reader): R $hydrate one root entity from its item in `data`
     *
     * @return array{0: list<R>, 1: list<list<\Furni\Results\Relation<object>>>, 2: ResultContext}
     */
    protected function executeEnriched(Terminal $terminal, ?int $limit, \Closure $hydrate): array
    {
        $plan = Planner::compile($this->context, $this->spec, $terminal, $limit, static::relationRegistry(), $this->rootMax());
        $plan->enforceFanOut();

        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        $deadline = $this->context->runtime->deadline($this->context->profile());
        [$envelope, $step] = Executor::request($this->context, $plan->root, $deadline);
        $roots = self::rows($envelope, $hydrate);

        [$enrichment, $fanOut] = $this->enrich($plan, $roots, $envelope, $deadline);
        $report = ExecutionReport::fromSteps(
            [$step->withRole('root'), ...$enrichment->steps],
            ($clock->monotonic() - $started) * 1000,
            ($step->dispatched() > 0 ? 1 : 0) + $enrichment->waves,
            $enrichment->deduplicated,
            $plan->initialFanOut,
            $fanOut->continuationPages(),
            $fanOut->running(),
            $plan->fanOutLimit,
            $enrichment->skipped,
        );

        return [$roots, $enrichment->relations, new ResultContext($envelope->meta, $envelope->response, $report)];
    }

    /**
     * Root first for one object: an exact lookup whose relations are scheduled
     * only after the root succeeded. With `$missingIsNull`, the **root's** 404 returns null (a
     * `find()`); a relation's failure, an outage or an authentication error still throws.
     *
     * @template R of object
     *
     * @param \Closure(Reader, ResultContext): R $hydrate the root from `data`; its context is the root response's
     * @param FanOut|null                        $fanOut  shared by a multi-get (which enforced phase A itself)
     *
     * @return array{0: R, 1: list<\Furni\Results\Relation<object>>, 2: ResultContext}|null
     */
    protected function executeOne(\Closure $hydrate, bool $missingIsNull = false, ?FanOut $fanOut = null, ?\Furni\Support\Deadline $deadline = null): ?array
    {
        $plan = Planner::compile($this->context, $this->spec, $missingIsNull ? Terminal::Find : Terminal::Get, null, static::relationRegistry(), 1);
        if ($fanOut === null) {
            $plan->enforceFanOut();
        }
        $fanOut ??= new FanOut($plan->fanOutLimit, $plan->initialFanOut);

        $clock = $this->context->runtime->clock;
        $started = $clock->monotonic();
        $deadline ??= $this->context->runtime->deadline($this->context->profile());
        try {
            [$envelope, $step] = Executor::request($this->context, $plan->root, $deadline);
        } catch (\Furni\Exceptions\NotFoundException $e) {
            if ($missingIsNull) {
                return null;
            }

            throw $e;
        }
        $step = $step->withRole('root');
        $rootWave = $step->dispatched() > 0 ? 1 : 0;
        $data = $envelope->data;
        if ($data === null || self::knownEmptyObject($envelope)) {
            throw self::unavailable($envelope);
        }
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new UnexpectedResponseException('Expected an object in `data`.', $envelope->response);
        }
        $rootContext = new ResultContext($envelope->meta, $envelope->response, ExecutionReport::fromSteps([$step], ($clock->monotonic() - $started) * 1000, $rootWave));
        try {
            $root = $hydrate(Reader::of($data, 'data'), $rootContext);
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $envelope->response, $e);
        }

        [$enrichment] = $this->enrich($plan, [$root], $envelope, $deadline, $fanOut);
        $report = ExecutionReport::fromSteps(
            [$step, ...$enrichment->steps],
            ($clock->monotonic() - $started) * 1000,
            $rootWave + $enrichment->waves,
            $enrichment->deduplicated,
            $plan->initialFanOut,
            $fanOut->continuationPages(),
            $fanOut->running(),
            $plan->fanOutLimit,
            $enrichment->skipped,
        );

        return [$root, $enrichment->relations[0] ?? [], new ResultContext($envelope->meta, $envelope->response, $report)];
    }

    /**
     * A spec for another operation of this family, built from this query. The collection's
     * filters, sort and `take()` belong to the collection and are **refused** rather than
     * silently dropped; relations carry over only when the other operation returns this family's
     * entities (`$keepRelations`), and are refused otherwise.
     *
     * @param array<string, string|int> $pathParams
     */
    final protected function derivedSpec(string $operation, string $what, string $whose, string $origin, bool $keepRelations = false, array $pathParams = []): QuerySpec
    {
        if ($this->spec->filters !== [] || $this->spec->sort !== null || $this->spec->take !== null) {
            throw new \InvalidArgumentException(sprintf('%s does not use %s filter(), sortBy() or take(). Call it on %s directly.', $what, $whose, $origin));
        }
        if (! $keepRelations && $this->spec->relations !== []) {
            throw new \InvalidArgumentException(sprintf('%s does not return the entities with() attaches data to, so with() does not apply to it.', $what));
        }

        return new QuerySpec($operation, $pathParams, relations: $keepRelations ? $this->spec->relations : [], fanOutLimit: $this->spec->fanOutLimit, partial: $this->spec->partial);
    }

    /**
     * Many exact lookups of this family (`getMany()`, `findMany()`): one root-first lookup per
     * distinct id, concurrently through the scheduler, under one wall budget and one fan-out
     * budget. Phase A, before any I/O, counts **every lookup plus each lookup's requested
     * relations**. The report is built from what the lookups recorded.
     *
     * @template R
     *
     * @param list<string>                                                    $keys   distinct ids, in request order
     * @param \Closure(string): QuerySpec                                     $spec   the exact lookup's spec for one id
     * @param \Closure(string, FanOut, \Furni\Support\Deadline): (R|null)     $lookup one lookup, sharing the budgets
     *
     * @return \Furni\Results\ResultMap<R>
     */
    final protected function lookUpMany(array $keys, \Closure $spec, \Closure $lookup): \Furni\Results\ResultMap
    {
        $runtime = $this->context->runtime;
        $clock = $runtime->clock;
        $started = $clock->monotonic();
        if ($keys === []) {
            return new \Furni\Results\ResultMap([], ExecutionReport::fromSteps([], 0.0, 0));
        }

        $plan = Planner::compile($this->context, $spec($keys[0]), Terminal::GetMany, null, static::relationRegistry(), count($keys));
        $initial = count($keys) + ($plan->initialFanOut ?? 0);
        if ($plan->fanOutLimit !== null && $initial > $plan->fanOutLimit) {
            throw \Furni\Exceptions\FanOutLimitException::initial($initial, $plan->fanOutLimit, sprintf('%d exact lookup(s) + %d relation request(s)', count($keys), $plan->initialFanOut ?? 0));
        }
        $fanOut = new FanOut($plan->fanOutLimit, $initial);
        $fanOut->schedule(count($keys), sprintf('%d exact lookup(s)', count($keys)));
        $deadline = $runtime->deadline($this->context->profile());

        $tasks = [];
        foreach ($keys as $key) {
            $tasks[] = static fn(): mixed => $lookup($key, $fanOut, $deadline);
        }
        [$results, $steps, $counts] = $runtime->scheduler->run($tasks);

        // Lookups run side by side, so the network waves are the deepest lookup's; a lookup that
        // found nothing still went to the network once.
        $waves = 0;
        foreach ($results as $result) {
            $waves = max($waves, $result instanceof \Furni\Results\Result ? $result->execution()->waves : 0);
        }
        foreach ($steps as $step) {
            $waves = max($waves, $step->dispatched() > 0 ? 1 : 0);
        }
        $report = ExecutionReport::fromSteps($steps, ($clock->monotonic() - $started) * 1000, $waves, $counts['deduplicated'], $initial, $fanOut->continuationPages(), $fanOut->running(), $plan->fanOutLimit, $counts['skipped']);

        return new \Furni\Results\ResultMap(array_combine($keys, $results), $report);
    }

    /**
     * The relation work for roots that were already resolved.
     *
     * @param list<object> $roots
     *
     * @return array{0: Enrichment, 1: FanOut}
     */
    protected function enrich(Plan $plan, array $roots, Envelope $root, \Furni\Support\Deadline $deadline, ?FanOut $fanOut = null): array
    {
        $fanOut ??= new FanOut($plan->fanOutLimit, $plan->initialFanOut);
        $registry = static::relationRegistry();
        if ($this->spec->relations === [] || $registry === null) {
            return [new Enrichment(array_fill(0, count($roots), []), [], 0, 0), $fanOut];
        }

        return [Enricher::enrich($this->context, $registry, $this->spec->relations, $plan->root->operation->id, $roots, $root, $fanOut, $deadline, $this->spec->partial), $fanOut];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('Queries hold a live client and cannot be serialized; serialize their results instead.');
    }

    protected function defaultTerminal(): Terminal
    {
        return Terminal::Get;
    }

    protected function defaultLimit(): ?int
    {
        return null;
    }

    /**
     * A copy with more filters, validated immediately (documented vocabularies only), so a typo
     * fails where it is written rather than at the terminal.
     *
     * @param array<string, mixed> $filters wire name => typed value; null = unchanged
     */
    protected function filtered(array $filters): static
    {
        ParamSerializer::serialize(Operations::get($this->spec->operation), $filters, checkRequired: false);

        return $this->withSpec($this->spec->withFilters($filters));
    }

    /** A copy of this query with another spec. */
    protected function withSpec(QuerySpec $spec): static
    {
        return new static($this->context, $spec);
    }

    protected function execute(Terminal $terminal, ?int $limit = null): Outcome
    {
        return Executor::run($this->context, Planner::compile($this->context, $this->spec, $terminal, $limit));
    }

    /**
     * Hydrates a result, turning contract violations into UnexpectedResponseException and a
     * `data: null` answer into DataUnavailableException (the availability says why).
     *
     * @template R
     *
     * @param callable(Reader, ResultContext): R $build
     *
     * @return R
     */
    protected static function object(Outcome $outcome, callable $build): mixed
    {
        $data = $outcome->root->data;
        $context = new ResultContext($outcome->root->meta, $outcome->root->response, $outcome->report);
        if ($data === null || self::knownEmptyObject($outcome->root)) {
            throw self::unavailable($outcome->root);
        }
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new UnexpectedResponseException('Expected an object in `data`.', $outcome->root->response);
        }

        try {
            return $build(Reader::of($data, 'data'), $context);
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $outcome->root->response, $e);
        }
    }

    /**
     * An empty object served under `known_empty` (serves `{}`, never `null`, for an
     * object with nothing in it). A single-object terminal reads it like the `null` it replaced:
     * there is no block to hydrate, and {@see unavailable()} reports the `KnownEmpty` availability
     * with its reason. (JSON `{}` decodes to an empty array, so the availability tells it apart.)
     */
    protected static function knownEmptyObject(Envelope $envelope): bool
    {
        return $envelope->data === [] && $envelope->meta->availability->state === \Furni\Enums\AvailabilityState::KnownEmpty;
    }

    /**
     * @template R
     *
     * @param callable(Reader, ResultContext): R $build per item
     *
     * @return array{0: list<R>, 1: ResultContext}
     */
    protected static function items(Outcome $outcome, callable $build): array
    {
        $context = new ResultContext($outcome->root->meta, $outcome->root->response, $outcome->report);

        return [self::rows($outcome->root, static fn(Reader $r): mixed => $build($r, $context)), $context];
    }

    /**
     * Hydrates the list in an envelope's `data`, with the same failure rules as {@see object()}.
     *
     * @template R
     *
     * @param callable(Reader): R $build per item
     *
     * @return list<R>
     */
    protected static function rows(Envelope $envelope, callable $build): array
    {
        $data = $envelope->data;
        if ($data === null) {
            throw self::unavailable($envelope);
        }
        if (! is_array($data) || ! array_is_list($data)) {
            throw new UnexpectedResponseException('Expected a list in `data`.', $envelope->response);
        }

        try {
            return Reader::of(['data' => $data])->listOf('data', $build);
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $envelope->response, $e);
        }
    }

    private static function unavailable(Envelope $envelope): DataUnavailableException
    {
        $availability = $envelope->meta->availability;

        return new DataUnavailableException(
            sprintf('Furni.info served no data (%s%s).', $availability->state->value ?: 'unrecognized', $availability->reason === null ? '' : ": {$availability->reason}"),
            $availability,
            $envelope->response,
        );
    }
}
