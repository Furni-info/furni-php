<?php

declare(strict_types=1);

namespace Furni\Execution\Middleware;

use Furni\Cache\CacheKey;
use Furni\Cache\CachePolicy;
use Furni\Execution\Middleware;
use Furni\Execution\Scheduler;
use Furni\Execution\Scheduling\Flight;
use Furni\Http\Request;
use Furni\Http\Response;
use Throwable;

/**
 * In-flight coalescing: concurrent identical requests of one Runtime share one
 * physical request. It sits below the cache (a fresh hit never gets here) and above retries (the
 * leader's retries serve every joiner).
 *
 * **Joining rules.** A request joins an outstanding one only when it is equivalent **and** its
 * execution policy is compatible, so nobody silently inherits another caller's policy:
 * - the same canonical request key (method, URL, Accept, cache partition);
 * - the same `If-None-Match` (the same validator from the cache stage);
 * - the same cache mode (default, revalidate, bypass);
 * - the same profile (retry and timeout policy);
 * - a leader whose deadline is no later than the joiner's (the leader finishes, or fails, within
 *   the joiner's own budget).
 * An incompatible request is sent independently; it is never merged.
 *
 * **Never coalesced:** `private, no-store` operations (`/meta/quota`), and anything outside a
 * scheduler task (sequential code cannot have an identical request in flight).
 *
 * **Lifetime.** The entry is removed when the leader settles: on success, on failure (every
 * joiner receives the same exception) and on cancellation (joiners then make their own request).
 * A later identical request is an ordinary request, answered by the HTTP cache policy, not by
 * coalescing. Entries never cross Runtimes.
 *
 * **Accounting.** A joiner's response is marked `coalesced`: its execution step points at the
 * leader's request id and counts no dispatch and no cost, so a batch report counts the physical
 * request once.
 *
 * @internal
 */
final class Coalesce implements Middleware
{
    /** @var array<string, Flight> */
    private array $flights = [];

    public function __construct(private readonly Scheduler $scheduler) {}

    public function process(Request $request, callable $next): Response
    {
        if (! $this->scheduler->inTask() || ! CachePolicy::mayUseCache($request)) {
            return $next($request);
        }
        $key = self::key($request);

        $flight = $this->flights[$key] ?? null;
        if ($flight !== null && $flight->acceptsDeadline($request->deadline)) {
            $this->scheduler->join($flight);
            if (! $flight->abandoned) {
                if ($flight->failure !== null) {
                    throw $flight->failure;
                }
                $response = $flight->response ?? throw new \LogicException('A settled flight has a response.');

                return $response->withCoalesced();
            }
            // The leader was cancelled: this request goes out on its own.
        }

        $mine = new Flight($key, $request->deadline);
        $leading = ! isset($this->flights[$key]);
        if ($leading) {
            $this->flights[$key] = $mine;
        }
        try {
            $response = $next($request);
            $mine->response = $response;

            return $response;
        } catch (Throwable $e) {
            if ($e instanceof \Furni\Execution\Scheduling\Cancelled) {
                $mine->abandoned = true;
            } else {
                $mine->failure = $e;
            }

            throw $e;
        } finally {
            if ($leading && ($this->flights[$key] ?? null) === $mine) {
                unset($this->flights[$key]);
            }
            if ($mine->response === null && $mine->failure === null) {
                $mine->abandoned = true;
            }
            $this->scheduler->settle($mine);
        }
    }

    /** How many requests are in flight right now (for tests: must be 0 between calls). */
    public function outstanding(): int
    {
        return count($this->flights);
    }

    private static function key(Request $request): string
    {
        return implode('|', [
            CacheKey::for($request),
            'inm='.($request->headers->get('If-None-Match') ?? ''),
            'mode='.($request->cacheMode === null ? 'default' : $request->cacheMode->value),
            'profile='.($request->profile === null ? '' : md5(serialize($request->profile))),
            'key='.($request->requiresKey ? '1' : '0'),
        ]);
    }
}
