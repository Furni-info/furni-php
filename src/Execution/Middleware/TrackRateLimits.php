<?php

declare(strict_types=1);

namespace Furni\Execution\Middleware;

use Furni\Execution\Middleware;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\RateLimit\CostLedger;
use Furni\RateLimit\RateLimitSnapshot;
use Furni\RateLimit\RateLimitState;
use Furni\Support\Clock;

/**
 * Stamps each response with the SDK's send and receive times and feeds its rate headers into the
 * client's {@see RateLimitState} and {@see CostLedger}. Runs once per attempt (inside the retry
 * loop), so a 429 that is retried still updates the picture, and the times are those of the
 * attempt that produced the response: earlier attempts and retry waits are not included.
 *
 * @internal
 */
final class TrackRateLimits implements Middleware
{
    public function __construct(
        private readonly RateLimitState $state,
        private readonly CostLedger $costs,
        private readonly Clock $clock,
    ) {}

    public function process(Request $request, callable $next): Response
    {
        $entered = $this->clock->now();
        $response = $next($request);
        // The scheduler stamps the real dispatch time of batched requests; otherwise it is now.
        $sentAt = $response->sentAt ?? $entered;
        $response = $response->withTiming($sentAt, $this->clock->now());
        $snapshot = RateLimitSnapshot::fromHeaders($response->headers, $this->clock->now(), $sentAt);

        $this->state->observe($snapshot);
        $this->costs->record($request->operation === null ? null : CostLedger::keyForUrl($request->operation, $request->url), $response->status, $snapshot->cost);

        return $response;
    }
}
