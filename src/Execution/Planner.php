<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Context\QueryContext;
use Furni\Exceptions\HotelContextRequiredException;
use Furni\Execution\Relations\CompletePagedRelation;
use Furni\Execution\Relations\PerEntityRequest;
use Furni\Execution\Relations\RelationRegistry;
use Furni\Execution\Relations\ServerEmbed;
use Furni\Operations\HotelParam;
use Furni\Operations\Operations;
use Furni\Query\QuerySpec;
use Furni\Query\Terminal;
use Furni\Results\Relation;

/**
 * Compiles a query into a {@see Plan} before any I/O.
 *
 * It applies the context: the hotel is added exactly where the operation's contract declares a
 * `hotel` parameter, and ignored for hotel-independent operations. A hotel-required operation
 * under the canonical context fails here.
 *
 * Relations: server embeds are folded into the root request (`include`), root-satisfied
 * relations cost nothing, and request-backed relations are counted into the **initial fan-out**
 * (root cardinality × requests per entity), which terminals enforce before any I/O. Relation
 * requests themselves are expanded, deduplicated and scheduled after the root succeeded
 * ({@see Enricher}).
 *
 * @internal
 */
final class Planner
{
    /**
     * @param RelationRegistry|null $relations the family's relations, when the query offers `with()`
     * @param int|null              $rootMax   the root's maximum cardinality when the operation itself
     *                                         fixes it (e.g. the nine hotels); paginated roots derive it
     */
    public static function compile(QueryContext $context, QuerySpec $spec, Terminal $terminal, ?int $limit = null, ?RelationRegistry $relations = null, ?int $rootMax = null): Plan
    {
        $operation = Operations::get($spec->operation);
        $query = $spec->filters;

        $hotel = $context->spec->hotel;
        if ($operation->hotel !== HotelParam::None && $hotel !== null) {
            $query['hotel'] = $hotel;
        }
        if ($operation->hotel === HotelParam::Required && $hotel === null) {
            throw HotelContextRequiredException::forOperation($operation->id, '$client->hotel(Hotel::NL)->…');
        }
        if ($spec->sort !== null) {
            $query['sort'] = $spec->sort;
        }
        if ($limit !== null) {
            $query['limit'] = $limit;
        }

        // The root's maximum cardinality, from the query alone.
        $max = match (true) {
            ! $operation->paginated => in_array($terminal, [Terminal::Get, Terminal::Find, Terminal::Action], true) ? 1 : $rootMax,
            $terminal === Terminal::First => 1,
            $terminal === Terminal::Page => $limit ?? $operation->param('limit')?->default,
            default => $spec->take,
        };

        $steps = [];
        $perEntity = 0;
        foreach ($spec->relations as $key) {
            if ($relations === null) {
                throw new \LogicException('This query has no relations.');
            }
            $definition = $relations->get($key);
            $strategy = $definition->strategy;
            if ($definition->requiresHotel && $hotel === null) {
                throw HotelContextRequiredException::forOperation($strategy instanceof PerEntityRequest ? $strategy->operation->id : Relation::label($key), '$client->hotel(Hotel::NL)->furni()->…->with('.Relation::label($key).')');
            }
            if ($definition->isSatisfiedBy($operation->id)) {
                $steps[] = new PlannedRelation(Relation::label($key), 'satisfied by the root', $operation->id, 0, 0);

                continue;
            }
            if ($strategy instanceof ServerEmbed) {
                $existing = $query[$strategy->param] ?? [];
                $query[$strategy->param] = [...(is_array($existing) ? $existing : [$existing]), $strategy->value];
                $steps[] = new PlannedRelation(Relation::label($key), 'server embed', $operation->id, 0, 0, "{$strategy->param}={$strategy->value} on the root request");

                continue;
            }
            $per = $strategy->initialRequestsPerEntity();
            $perEntity += $per;
            $target = $strategy instanceof CompletePagedRelation || $strategy instanceof PerEntityRequest ? $strategy->operation->id : $operation->id;
            $steps[] = new PlannedRelation(
                Relation::label($key),
                $strategy instanceof CompletePagedRelation ? 'complete paged relation' : 'per-entity request',
                $target,
                $per,
                $max === null ? null : $max * $per,
                $strategy instanceof CompletePagedRelation ? sprintf('loaded completely at %d per page; continuation pages count against the fan-out limit as they are discovered', $strategy->pageSize()) : null,
            );
        }

        $initial = $perEntity === 0 ? 0 : ($max === null ? null : $max * $perEntity);
        $fanOutLimit = $spec->fanOutLimit === false ? null : ($spec->fanOutLimit ?? $context->runtime->config->fanOutLimit);
        $root = new PlannedRequest($operation, $spec->pathParams, $query);

        return new Plan(
            terminal: $terminal->value,
            root: $root,
            // A walk (stream, list) is bounded by take (null: unbounded); a single page by its limit.
            maxRootResults: $operation->paginated && in_array($terminal, [Terminal::Stream, Terminal::List], true) ? $spec->take : $limit,
            relationSteps: $steps,
            initialFanOut: $initial,
            cost: Plan::estimate($root, $steps, $context->runtime->costs, $max),
            paging: $operation->paginated ? self::paging($terminal, $limit, $spec->take, $operation->param('limit')?->max) : null,
            fanOutLimit: $fanOutLimit,
        );
    }

    private static function paging(Terminal $terminal, ?int $limit, ?int $take, ?int $max): string
    {
        $size = $limit === null ? "the server's default page size" : "limit {$limit}";

        return match (true) {
            $terminal === Terminal::Page => "exactly 1 page, {$size}",
            $terminal === Terminal::First => 'limit 1, exactly 1 page (an empty page with a next cursor is refused, never followed)',
            $take !== null && $max !== null => sprintf('%s first, then the remainder; at least %d page(s) for %d items, stopping when satisfied or at the last page', $size, (int) ceil($take / $max), $take),
            default => "{$size} per page, one page at a time as items are consumed, until the last page",
        };
    }
}
