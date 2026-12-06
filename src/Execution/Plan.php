<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Exceptions\FanOutLimitException;
use Furni\RateLimit\CostLedger;
use Stringable;

/**
 * What a terminal will do, compiled before any I/O. Inspect it with `$query->plan()` ; `echo $plan` prints a readable summary.
 *
 * - `root` is the root request (relation embeds already folded into its `include`).
 * - `relationSteps` lists each requested relation and its strategy.
 * - `initialFanOut` is the relation work knowable from the query alone: the root's maximum
 *   cardinality × relation requests per entity (embeds and root-satisfied relations count 0;
 *   paged relations count their first page). Null means unbounded (an unbounded stream with
 *   request-backed relations). It is an N+1 guard, **not** a worst case or a quota guarantee:
 *   continuation pages are checked against the limit as they are discovered.
 * - `fanOutLimit` is the limit in force (null: `withoutFanOutLimit()`).
 */
final class Plan implements Stringable
{
    /**
     * @param list<PlannedRelation> $relationSteps
     */
    public function __construct(
        public readonly string $terminal,
        public readonly PlannedRequest $root,
        public readonly ?int $maxRootResults,
        public readonly array $relationSteps,
        public readonly ?int $initialFanOut,
        private readonly CostEstimate $cost,
        /** How a paginated root is paged (null: not paginated), e.g. "limit 200 per page, up to 2 pages". */
        public readonly ?string $paging = null,
        public readonly ?int $fanOutLimit = null,
    ) {}

    /** Plans are plain data: this is fixed when the plan is compiled. */
    public function estimatedCost(): CostEstimate
    {
        return $this->cost;
    }

    /** Whether the initial fan-out is within the limit (terminals throw before I/O when it is not). */
    public function withinFanOutLimit(): bool
    {
        return $this->fanOutLimit === null || ($this->initialFanOut !== null && $this->initialFanOut <= $this->fanOutLimit);
    }

    /** @internal phase A: throws before any request when the initial fan-out exceeds the limit */
    public function enforceFanOut(): void
    {
        if (! $this->withinFanOutLimit() && $this->fanOutLimit !== null) {
            $detail = implode(' + ', array_map(
                static fn(PlannedRelation $r): string => sprintf('%s: %s', $r->relation, $r->initialRequests === null ? 'one request per entity of an unbounded collection' : "{$r->initialRequests} request(s)"),
                array_filter($this->relationSteps, static fn(PlannedRelation $r): bool => $r->requestsPerEntity > 0),
            ));

            throw FanOutLimitException::initial($this->initialFanOut, $this->fanOutLimit, $detail);
        }
    }

    /**
     * @param list<PlannedRelation> $relations
     */
    public static function estimate(PlannedRequest $root, array $relations, CostLedger $costs, ?int $rootMax = null): CostEstimate
    {
        $include = $root->query['include'] ?? null;
        $names = [];
        foreach (is_array($include) ? $include : [$include] as $name) {
            if (is_string($name)) {
                $names[] = $name;
            } elseif ($name instanceof \BackedEnum) {
                $names[] = (string) $name->value;
            }
        }
        $rootKey = CostLedger::keyFor($root->operation->id, $names);
        $per = [$rootKey => $costs->expected($rootKey)];
        $total = $per[$rootKey];
        $learned = $costs->isLearned($rootKey) ? 1 : 0;
        $known = 1;
        foreach ($relations as $relation) {
            if ($relation->requestsPerEntity === 0) {
                continue;
            }
            $per[$relation->operation] = $costs->expected($relation->operation);
            $learned += $costs->isLearned($relation->operation) ? 1 : 0;
            $known++;
            $total += $per[$relation->operation] * ($relation->initialRequests ?? ($rootMax ?? 1) * $relation->requestsPerEntity);
        }
        $basis = match (true) {
            $learned === $known => CostBasis::Learned,
            $learned === 0 => CostBasis::Default,
            default => CostBasis::Mixed,
        };

        // min: every request could be a fresh cache hit, except never-cached operations.
        $min = $root->operation->noStore ? $per[$rootKey] : 0;

        return new CostEstimate($min, $total, $basis, $per);
    }

    public function __toString(): string
    {
        $cost = $this->estimatedCost();
        $lines = [
            sprintf('Plan for %s (%s)', $this->root->operation->id, $this->terminal),
            sprintf('  root        %s  %s%s', $this->root->operation->path, $this->paging ?? '1 request', $this->maxRootResults === null ? '' : ", max {$this->maxRootResults} results"),
        ];
        if ($this->relationSteps === []) {
            $lines[] = '  relations   none';
        } else {
            foreach ($this->relationSteps as $i => $relation) {
                $lines[] = sprintf(
                    '  %s %s → %s (%s)%s%s',
                    $i === 0 ? 'relations  ' : '           ',
                    $relation->relation,
                    $relation->operation,
                    $relation->strategy,
                    $relation->requestsPerEntity === 0 ? ', no extra request' : sprintf(', up to %s request(s)', $relation->initialRequests ?? 'unbounded'),
                    $relation->note === null ? '' : "; {$relation->note}",
                );
            }
        }
        $lines[] = sprintf(
            '  fan-out     initial %s (%s)%s',
            $this->initialFanOut ?? 'unbounded',
            $this->fanOutLimit === null ? 'no limit' : "limit {$this->fanOutLimit}",
            $this->withinFanOutLimit() ? ' ok; continuation pages are checked against the limit as they are discovered' : ' EXCEEDS THE LIMIT: the terminal will refuse before any request',
        );
        $lines[] = sprintf('  cost        %d to %d%s (%s)', $cost->min, $cost->max, in_array($this->terminal, ['stream', 'list'], true) && $this->paging !== null ? ' per page' : '', $cost->basis->value);
        $lines[] = '  note        fresh cache hits, deduplication and coalescing can reduce network work; costs are learned from X-RateLimit-Cost and may change (they are server policy)';

        return implode("\n", $lines);
    }
}
