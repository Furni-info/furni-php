<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Context\QueryContext;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\TransportException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Execution\Relations\CompletePagedRelation;
use Furni\Execution\Relations\PerEntityRequest;
use Furni\Execution\Relations\RelationDefinition;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Execution\Relations\ServerEmbed;
use Furni\Hydration\HydrationException;
use Furni\Operations\Operation;
use Furni\Results\Relation;
use Furni\Results\RelationFailure;
use Furni\Support\Deadline;
use Throwable;
use UnitEnum;

/**
 * Runs the relation work of one terminal after its root **succeeded**, in the
 * agreed order:
 *
 * 1. expand relation work from the root entities;
 * 2. decide `NotApplicable` from root fields only, and read relations the root satisfies or the
 *    server embedded (no requests);
 * 3. plan-deduplicate the remaining requests by canonical URL (also under `Cache::bypass()`: this
 *    is not the HTTP cache);
 * 4. count them against the fan-out limit, then hand them to the Runtime's scheduler, where fresh
 *    cache hits resolve without I/O and the rest run concurrently, paced and coalesced;
 * 5. assemble one relation state per root and relation.
 *
 * Fail-fast by default: the first failure propagates (after the batch it belongs to settles). With
 * `allowPartial()`, a relation whose **server request** failed becomes `Unavailable` carrying a
 * {@see RelationFailure}; local decisions (fan-out, deadline, configuration) always propagate.
 *
 * @internal
 */
final class Enricher
{
    /**
     * @param list<UnitEnum> $requested
     * @param list<object>   $roots
     */
    public static function enrich(
        QueryContext $context,
        RelationRegistry $registry,
        array $requested,
        string $rootOperation,
        array $roots,
        Envelope $root,
        FanOut $fanOut,
        Deadline $deadline,
        bool $partial,
    ): Enrichment {
        /** @var list<list<Relation<object>>> $relations */
        $relations = array_fill(0, count($roots), []);
        /** @var array<string, array{definition: RelationDefinition, request: PlannedRequest, consumers: list<array{int, UnitEnum}>}> $work */
        $work = [];
        $consumers = 0;
        $skipped = 0;

        foreach ($requested as $key) {
            $definition = $registry->get($key);
            foreach ($roots as $i => $entity) {
                $label = ($registry->entity)($entity);
                $reason = $definition->notApplicable === null ? null : ($definition->notApplicable)($entity);
                if ($reason !== null) {
                    $relations[$i][] = Relation::notApplicable($key, $label, $reason);
                    $skipped++;

                    continue;
                }
                if ($definition->isSatisfiedBy($rootOperation)) {
                    $relations[$i][] = Relation::loaded($key, $label, ($definition->satisfiedBy[$rootOperation])($entity, $root), $root->meta, $root->response);
                    $skipped++;

                    continue;
                }
                $strategy = $definition->strategy;
                if ($strategy instanceof ServerEmbed) {
                    $relations[$i][] = ($strategy->extract)($entity, $root);
                    $skipped++;

                    continue;
                }
                if (! $strategy instanceof PerEntityRequest && ! $strategy instanceof CompletePagedRelation) {
                    throw new \LogicException('Unknown relation strategy '.$strategy::class);
                }
                $query = $strategy instanceof CompletePagedRelation ? ['limit' => $strategy->pageSize()] : [];
                $request = self::planned($context, $strategy->operation, ($strategy->pathParams)($entity), $query, $strategy->localized);
                $url = $context->runtime->requests->build($request->operation, $request->pathParams, $request->query)->url;
                $work[$url] ??= ['definition' => $definition, 'request' => $request, 'consumers' => []];
                $work[$url]['consumers'][] = [$i, $key];
                $consumers++;
            }
        }

        if ($work === []) {
            $context->runtime->scheduler->recordCounts(0, $skipped, 0, 0);

            return new Enrichment(self::ordered($relations, $requested), [], 0, 0, $skipped);
        }
        $fanOutBefore = $fanOut->running();
        $continuationBefore = $fanOut->continuationPages();

        $fanOut->schedule(count($work), sprintf('%d relation request(s) for %d entit%s', count($work), count($roots), count($roots) === 1 ? 'y' : 'ies'));

        $tasks = [];
        foreach ($work as $item) {
            $tasks[] = static fn(): array => self::resolve($context, $item['definition'], $item['request'], $fanOut, $deadline, $partial);
        }
        $results = $context->runtime->scheduler->all($tasks);

        $steps = [];
        $waves = 0;
        foreach (array_values($work) as $n => $item) {
            [$outcome, $taskSteps] = $results[$n];
            array_push($steps, ...$taskSteps);
            // Network waves: a relation served from the cache adds none; a paged relation's
            // dispatched pages are sequential rounds.
            $waves = max($waves, count(array_filter($taskSteps, static fn(ExecutionStep $s): bool => $s->dispatched() > 0)));
            foreach ($item['consumers'] as [$i, $key]) {
                $relations[$i][] = $outcome($key, ($registry->entity)($roots[$i]));
            }
        }

        $context->runtime->scheduler->recordCounts($consumers - count($work), $skipped, $fanOut->running() - $fanOutBefore, $fanOut->continuationPages() - $continuationBefore);

        return new Enrichment(self::ordered($relations, $requested), $steps, $consumers - count($work), $waves, $skipped);
    }

    /**
     * One relation request (or complete paged walk), and a factory for each consumer's Relation.
     *
     * @return array{0: \Closure(UnitEnum, string): Relation<object>, 1: list<ExecutionStep>, 2: int}
     */
    private static function resolve(QueryContext $context, RelationDefinition $definition, PlannedRequest $request, FanOut $fanOut, Deadline $deadline, bool $partial): array
    {
        $strategy = $definition->strategy;
        $steps = [];
        try {
            if ($strategy instanceof CompletePagedRelation) {
                $pages = self::walk($context, $strategy, $request, $fanOut, $deadline, $steps, $definition->key);
                $first = $pages[0];
                if ($first->data === null) {
                    return [self::unavailableFrom($first), $steps, count($pages)];
                }
                foreach ($pages as $n => $page) {
                    if ($page->data === null) {
                        // A required continuation served no data: the relation is incomplete. The
                        // available prefix is never assembled as if it were the whole relation.
                        return [self::unavailableFrom($page, sprintf('continuation page %d of %d served no data, so the relation is incomplete and was not assembled', $n + 1, count($pages))), $steps, count($pages)];
                    }
                }
                $value = self::hydrate(static fn(): object => ($strategy->hydrate)($pages), $first);

                return [static fn(UnitEnum $key, string $entity): Relation => Relation::loaded($key, $entity, $value, $first->meta, $first->response), $steps, count($pages)];
            }

            [$envelope, $step] = Executor::request($context, $request, $deadline);
            $steps[] = $step->withRole('relation '.Relation::label($definition->key));
            if ($envelope->data === null) {
                return [self::unavailableFrom($envelope), $steps, 1];
            }
            if (! $strategy instanceof PerEntityRequest) {
                throw new \LogicException('Unexpected strategy.');
            }
            $value = self::hydrate(static fn(): object => ($strategy->hydrate)($envelope), $envelope);

            return [static fn(UnitEnum $key, string $entity): Relation => Relation::loaded($key, $entity, $value, $envelope->meta, $envelope->response), $steps, 1];
        } catch (Throwable $e) {
            $failed = Executor::failedStep($request->operation->id, $e);
            if ($failed !== null) {
                $steps[] = $failed->withRole('relation '.Relation::label($definition->key).' (failed)');
            }
            if (! $partial || ! self::isServerFailure($e)) {
                throw $e;
            }
            $failure = RelationFailure::of($e);

            return [static fn(UnitEnum $key, string $entity): Relation => Relation::unavailable($key, $entity, "the request failed ({$failure->message})", failure: $failure), $steps, 1];
        }
    }

    /**
     * Follows a paged relation to its end at the maximum page size, counting continuation pages
     * against the fan-out limit before each is scheduled.
     *
     * @param list<ExecutionStep> $steps
     *
     * @return list<Envelope>
     */
    private static function walk(QueryContext $context, CompletePagedRelation $strategy, PlannedRequest $request, FanOut $fanOut, Deadline $deadline, array &$steps, UnitEnum $key): array
    {
        $pages = [];
        $followed = [];
        $counted = 0; // continuation pages already reserved from an authoritative count
        $cursor = null;
        $label = Relation::label($key);
        while (true) {
            if ($cursor !== null) {
                if (isset($followed[$cursor])) {
                    throw new UnexpectedResponseException(sprintf('Furni.info returned a next_cursor already followed while loading %s completely; the walk stopped instead of repeating pages.', $label), end($pages) === false ? throw new \LogicException('no page') : end($pages)->response);
                }
                $followed[$cursor] = true;
                if ($counted > 0) {
                    $counted--;
                } else {
                    $fanOut->continuation(1, "a continuation page of {$label}");
                }
            }
            $page = new PlannedRequest($request->operation, $request->pathParams, $cursor === null ? $request->query : [...$request->query, 'cursor' => $cursor]);
            [$envelope, $step] = Executor::request($context, $page, $deadline);
            $steps[] = $step->withRole($cursor === null ? "relation {$label}" : "relation {$label}, continuation page");
            $pages[] = $envelope;
            if ($envelope->data !== null && $envelope->meta->page === null) {
                // Without pagination metadata the walk cannot know whether it is finished.
                throw new UnexpectedResponseException(sprintf('A page of the paginated relation %s carried no meta.page, so the SDK cannot tell whether it is complete.', $label), $envelope->response);
            }

            if ($cursor === null && $envelope->data !== null) {
                // Phase B from an authoritative count: reserve the remaining pages before scheduling any.
                $total = $strategy->total === null ? null : ($strategy->total)($envelope);
                $total ??= $envelope->meta->page?->total;
                $page = $envelope->meta->page;
                $count = $page !== null ? $page->count : (is_array($envelope->data) ? count($envelope->data) : 0);
                if ($total !== null && $envelope->meta->page?->nextCursor !== null) {
                    $remaining = (int) ceil(max(0, $total - $count) / $strategy->pageSize());
                    $fanOut->continuation($remaining, sprintf('%d continuation page(s) of %s (%d items at %d per page)', $remaining, $label, $total, $strategy->pageSize()));
                    $counted = $remaining;
                }
            }
            $cursor = $envelope->meta->page?->nextCursor;
            if ($cursor === null || $envelope->data === null) {
                return $pages;
            }
        }
    }

    /** @return \Closure(UnitEnum, string): Relation<object> */
    private static function unavailableFrom(Envelope $envelope, ?string $context = null): \Closure
    {
        $availability = $envelope->meta->availability;
        $reason = sprintf('%sthe server served no data (%s%s)', $context === null ? '' : "{$context}: ", $availability->state->value ?: 'unrecognized', $availability->reason === null ? '' : ": {$availability->reason}");

        return static fn(UnitEnum $key, string $entity): Relation => Relation::unavailable($key, $entity, $reason, $envelope->meta, $envelope->response, $availability);
    }

    /** @param \Closure(): object $build */
    private static function hydrate(\Closure $build, Envelope $envelope): object
    {
        try {
            return $build();
        } catch (HydrationException $e) {
            throw new UnexpectedResponseException($e->getMessage(), $envelope->response, $e);
        }
    }

    /**
     * Failures of the server request itself; everything else (fan-out, deadline, configuration,
     * programming errors) is a local decision and always propagates.
     */
    private static function isServerFailure(Throwable $e): bool
    {
        // FanOutLimitException and DeadlineExceededException are not among these: they propagate.
        return $e instanceof FurniApiException || $e instanceof TransportException || $e instanceof UnexpectedResponseException;
    }

    /**
     * @param array<string, string|int> $pathParams
     * @param array<string, mixed>      $query
     */
    private static function planned(QueryContext $context, Operation $operation, array $pathParams, array $query, bool $localized): PlannedRequest
    {
        $hotel = $context->spec->hotel;
        if ($localized && $hotel !== null && $operation->hotel !== \Furni\Operations\HotelParam::None) {
            $query['hotel'] = $hotel;
        }

        return new PlannedRequest($operation, $pathParams, $query);
    }

    /**
     * Each root's relations in the order they were requested.
     *
     * @param list<list<Relation<object>>> $relations
     * @param list<UnitEnum>               $requested
     *
     * @return list<list<Relation<object>>>
     */
    private static function ordered(array $relations, array $requested): array
    {
        $order = array_flip(array_map(static fn(UnitEnum $k): string => Relation::label($k), $requested));
        foreach ($relations as $i => $list) {
            usort($list, static fn(Relation $a, Relation $b): int => $order[Relation::label($a->key)] <=> $order[Relation::label($b->key)]);
            $relations[$i] = $list;
        }

        return $relations;
    }
}
