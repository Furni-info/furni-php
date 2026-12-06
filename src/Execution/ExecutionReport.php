<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Cache\CacheStatus;

/**
 * What a terminal operation actually did: available on every result as `->execution()`. Every
 * request is explained by exactly one step (`steps`, each with its `role`).
 *
 * - `requests` counts **logical** requests: one per step (root, root pages, relation requests,
 *   relation continuation pages).
 * - `network` counts **physical dispatches**: attempts actually sent, retries and 304
 *   revalidations included. Cache hits and coalesced steps dispatch nothing.
 * - `retries` counts attempts beyond the first of each step.
 * - `cost` sums every `X-RateLimit-Cost` of this operation's own dispatches; cache hits and
 *   coalesced steps add nothing, so a shared physical request is never charged twice.
 * - `cacheHits` / `revalidated`: steps served locally / answered by a 304.
 * - `coalesced`: steps that joined another caller's identical in-flight request.
 * - `deduplicated`: planned relation requests collapsed within this operation (plan dedupe:
 *   they have no step, because no request was made for them).
 * - `skipped`: relation values resolved without any request: satisfied by the root, embedded by the
 *   server, or not applicable per the contract.
 * - `initialFanOut` (null: unbounded), `continuationPages` and `fanOut` (the running total):
 *   the fan-out accounting of relation work; `fanOutLimit` null means no limit.
 * - `waves`: sequential rounds (the root, then relations; a paged relation's continuations).
 *
 * A report describes one operation only; attempts are recorded per logical request, never in
 * shared state, so concurrent operations cannot contaminate each other's accounting.
 */
final readonly class ExecutionReport
{
    /**
     * @param list<ExecutionStep> $steps
     */
    public function __construct(
        public int $requests,
        public int $network,
        public int $cacheHits,
        public int $revalidated,
        public int $deduplicated,
        public int $coalesced,
        public int $retries,
        public int $cost,
        public float $durationMs,
        public int $waves,
        public array $steps,
        public ?int $initialFanOut = 0,
        public int $continuationPages = 0,
        public int $fanOut = 0,
        public ?int $fanOutLimit = null,
        public int $skipped = 0,
    ) {}

    /**
     * @param list<ExecutionStep> $steps
     */
    public static function fromSteps(
        array $steps,
        float $durationMs,
        int $waves,
        int $deduplicated = 0,
        ?int $initialFanOut = 0,
        int $continuationPages = 0,
        int $fanOut = 0,
        ?int $fanOutLimit = null,
        int $skipped = 0,
    ): self {
        $network = 0;
        $retries = 0;
        $cost = 0;
        $hits = 0;
        $revalidated = 0;
        $coalesced = 0;
        foreach ($steps as $step) {
            $network += $step->dispatched();
            $retries += $step->coalesced ? 0 : max(0, count($step->attempts) - 1);
            $cost += $step->coalesced ? 0 : ($step->cost ?? 0);
            $hits += $step->cache === CacheStatus::Hit ? 1 : 0;
            $revalidated += $step->cache === CacheStatus::Revalidated ? 1 : 0;
            $coalesced += $step->coalesced ? 1 : 0;
        }

        return new self(
            requests: count($steps),
            network: $network,
            cacheHits: $hits,
            revalidated: $revalidated,
            deduplicated: $deduplicated,
            coalesced: $coalesced,
            retries: $retries,
            cost: $cost,
            durationMs: round($durationMs, 3),
            waves: $waves,
            steps: $steps,
            initialFanOut: $initialFanOut,
            continuationPages: $continuationPages,
            fanOut: $fanOut,
            fanOutLimit: $fanOutLimit,
            skipped: $skipped,
        );
    }

    /**
     * Several reports as one (a `concurrently()` batch): steps concatenated in task order. A
     * physical request shared by several tasks is counted once, by its leader.
     *
     * @param list<self> $reports
     */
    public static function combine(array $reports, float $durationMs, int $waves): self
    {
        $steps = [];
        $deduplicated = 0;
        $continuation = 0;
        $fanOut = 0;
        $skipped = 0;
        foreach ($reports as $report) {
            array_push($steps, ...$report->steps);
            $deduplicated += $report->deduplicated;
            $continuation += $report->continuationPages;
            $fanOut += $report->fanOut;
            $skipped += $report->skipped;
        }

        return self::fromSteps($steps, $durationMs, $waves, $deduplicated, null, $continuation, $fanOut, null, $skipped);
    }

    /** "12 logical request(s), 3 dispatched, 8 from cache, 1 coalesced, 0 deduplicated, cost 3, 2 wave(s)" */
    public function summary(): string
    {
        return sprintf(
            '%d logical request(s), %d dispatched (%d retr%s), %d from cache, %d revalidated, %d coalesced, %d deduplicated, %d relation(s) without a request, cost %d, %d wave(s)',
            $this->requests,
            $this->network,
            $this->retries,
            $this->retries === 1 ? 'y' : 'ies',
            $this->cacheHits,
            $this->revalidated,
            $this->coalesced,
            $this->deduplicated,
            $this->skipped,
            $this->cost,
            $this->waves,
        );
    }
}
