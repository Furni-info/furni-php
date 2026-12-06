<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Cache\CacheStatus;
use Furni\Context\QueryContext;
use Furni\Exceptions\DeadlineExceededException;
use Furni\Exceptions\FurniApiException;
use Furni\Exceptions\TransportException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Support\Deadline;
use Throwable;

/**
 * Runs a compiled {@see Plan} within one wall budget (the profile's) and reports what happened.
 *
 * {@see request()} is the unit every terminal is built from: one logical request through the
 * standard pipeline (cache, retries, rate-limit tracking, authentication), returned with the
 * {@see ExecutionStep} that accounts for it. Paginated terminals make one such request per page.
 *
 * @internal
 */
final class Executor
{
    public static function run(QueryContext $context, Plan $plan): Outcome
    {
        $runtime = $context->runtime;
        $started = $runtime->clock->monotonic();

        [$envelope, $step] = self::request($context, $plan->root, $runtime->deadline($context->profile()));

        return new Outcome($envelope, ExecutionReport::fromSteps([$step], ($runtime->clock->monotonic() - $started) * 1000, 1));
    }

    /**
     * One logical request, within the given deadline, and its accounting.
     *
     * @return array{0: Envelope, 1: ExecutionStep}
     */
    public static function request(QueryContext $context, PlannedRequest $request, Deadline $deadline): array
    {
        // Recording for concurrent batches happens in Runtime::send(), the one boundary every SDK
        // request (typed or raw) passes; nothing is recorded here, so nothing is counted twice.
        $envelope = $context->runtime->call($request->operation, $request->pathParams, $request->query, $context->profile(), $deadline, $context->spec->cache);

        return [$envelope, self::step($request->operation->id, $envelope->response)];
    }

    /**
     * The accounting for a request that failed, from the failure's own attempt log, so work that
     * ended in an error (a rejected cursor, an outage, an exhausted budget) is never unreported.
     * Null for failures that happened before any request.
     */
    public static function failedStep(?string $operation, Throwable $e): ?ExecutionStep
    {
        [$url, $status, $requestId, $attempts] = match (true) {
            $e instanceof FurniApiException, $e instanceof UnexpectedResponseException => [$e->response()->url(), $e->response()->status(), $e->response()->requestId(), $e->response()->attemptLog()],
            $e instanceof TransportException => [$e->request()->url, 0, null, $e->attemptLog()],
            $e instanceof DeadlineExceededException => [null, $e->lastResponse()?->status() ?? 0, $e->lastResponse()?->requestId(), $e->attemptLog()],
            default => [null, 0, null, []],
        };

        return $attempts === [] ? null : ExecutionStep::of($operation, $url, $status, $requestId, $attempts);
    }

    /** The accounting of one completed logical request (typed or raw). */
    public static function step(?string $operation, \Furni\Http\ResponseInfo $response): ExecutionStep
    {
        $cache = $response->cache()->status;
        $attempts = $response->attemptLog();
        if ($attempts === [] && $cache !== CacheStatus::Hit) {
            // A dispatched request that recorded no attempts: account for the one response. A cache
            // hit made no request and must never be counted as one.
            $attempts = [new Attempt(1, $response->status(), $response->requestId(), $response->cost(), $response->durationMs())];
        }

        return ExecutionStep::of($operation, $response->url(), $response->status(), $response->requestId(), $attempts, $cache, $response->coalesced());
    }
}
