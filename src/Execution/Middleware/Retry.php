<?php

declare(strict_types=1);

namespace Furni\Execution\Middleware;

use Furni\Events\AttemptFinished;
use Furni\Events\Events;
use Furni\Events\RetryScheduled;
use Furni\Exceptions\DeadlineExceededException;
use Furni\Exceptions\Problem;
use Furni\Exceptions\TransportException;
use Furni\Execution\Attempt;
use Furni\Execution\Middleware;
use Furni\Execution\Scheduling\DispatchExpired;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\ResponseInfo;
use Furni\Profile;
use Furni\RateLimit\RateLimitSnapshot;
use Furni\RateLimit\RetryAfter;
use Furni\Support\Clock;
use Furni\Support\Redactor;
use Furni\Support\Sleeper;
use Random\Randomizer;

/**
 * Bounded, profile-governed retries. All operations are idempotent GETs, so a retry never
 * repeats a side effect; the bounds exist because callers are waiting.
 *
 * | Condition                                            | Retried?                                             |
 * |------------------------------------------------------|------------------------------------------------------|
 * | no response at all (connect, TLS, timeout, reset)    | up to `transportRetries`, exponential back-off + jitter |
 * | 502 / 504 from a gateway in front of the API         | as a transport failure                               |
 * | 429 `rate-limit-exceeded`, layer `burst` or `ip`     | if the wait ≤ `rateLimitMaxWait`, up to `rateLimitRetries` |
 * | 429 without a problem body (a front proxy)           | as burst; without `Retry-After`, a jittered back-off |
 * | 429 layer `daily`, `upstream`, `streams`; `quota-exceeded` | **never**: waiting minutes or hours is not a retry |
 * | 503 `temporarily-unavailable`                        | if the wait ≤ `unavailableMaxWait`, up to `unavailableRetries` |
 * | anything else                                        | never                                                |
 *
 * The operation's deadline (the profile's wall budget) is enforced before **every** attempt:
 * - nothing is dispatched once it is exhausted ({@see DeadlineExceededException});
 * - each attempt's connect and request timeouts are capped to the time left, overrides included;
 * - a retry wait is only started if an attempt can still follow it. When it cannot, the last
 *   response is returned unchanged and becomes the typed exception the caller sees.
 *
 * This is the one stage that sees every physical attempt, so it emits the attempt-level events
 * ({@see AttemptFinished}, {@see RetryScheduled}): once per dispatch, never for a cache hit or a
 * coalesced join (neither reaches this stage).
 *
 * @internal
 */
final class Retry implements Middleware
{
    private const RETRYABLE_RATE_LAYERS = ['burst', 'ip'];

    public function __construct(
        private readonly Profile $defaultProfile,
        private readonly Clock $clock,
        private readonly Sleeper $sleeper,
        private readonly Randomizer $random = new Randomizer(),
        private readonly ?Events $events = null,
        private readonly ?Redactor $redactor = null,
    ) {}

    public function process(Request $request, callable $next): Response
    {
        $profile = $request->profile ?? $this->defaultProfile;
        $used = ['transport' => 0, 'rate' => 0, 'unavailable' => 0];
        /** @var list<Attempt> $log operation-local: it lives in this call only */
        $log = [];
        $last = null;
        $lastFailure = null;

        while (true) {
            // Before every attempt: never dispatch once the budget is exhausted, and never let one
            // attempt run past it (explicit timeout overrides included).
            $deadline = $request->deadline;
            if ($deadline !== null && $deadline->isExhausted()) {
                throw new DeadlineExceededException($deadline->budget(), count($log), $last === null ? null : new ResponseInfo($last), $lastFailure, $log);
            }
            $attemptRequest = $deadline === null || $deadline->isUnbounded()
                ? $request
                : $request->withTimeouts($deadline->cap($request->connectTimeout), $deadline->cap($request->timeout));
            $number = count($log) + 1;

            try {
                $response = $next($attemptRequest);
            } catch (DispatchExpired) {
                // The budget ran out while the request waited to be sent: it was never dispatched.
                throw new DeadlineExceededException($deadline?->budget(), count($log), $last === null ? null : new ResponseInfo($last), $lastFailure, $log);
            } catch (TransportException $e) {
                $attempt = new Attempt($number, null, null, null, null, $e->getMessage());
                $this->attempted($request, $attempt);
                $wait = $this->backoff($profile, $used['transport'] + 1);
                if ($used['transport'] >= $profile->transportRetries || ! $this->mayWait($request, $wait)) {
                    throw $e->withAttemptLog([...$log, $attempt]);
                }
                $this->retrying($request, $attempt, 'transport', $wait);
                $log[] = $attempt->retriedAfter('transport', $wait);
                $used['transport']++;
                $this->sleeper->sleep($wait);
                $last = null;
                $lastFailure = $e;

                continue;
            }

            $attempt = new Attempt(
                $number,
                $response->status,
                $response->headers->get('X-Request-Id'),
                RateLimitSnapshot::fromHeaders($response->headers, $this->clock->now())->cost,
                $response->durationMs,
                timings: $response->timings,
            );
            $this->attempted($request, $attempt);
            [$kind, $wait] = $this->classify($response, $profile, $used);
            if ($kind === null || $wait === null || ! $this->mayWait($request, $wait)) {
                return $response->withAttemptLog([...$log, $attempt]);
            }
            $this->retrying($request, $attempt, $kind, $wait);
            $log[] = $attempt->retriedAfter($kind, $wait);
            $used[$kind]++;
            $this->sleeper->sleep($wait);
            $last = $response;
            $lastFailure = null;
        }
    }

    private function attempted(Request $request, Attempt $attempt): void
    {
        if ($this->events === null || $request->callId === null || ! $this->events->active()) {
            return;
        }
        $this->events->emit(new AttemptFinished(
            $request->callId,
            $request->operation,
            $request->method,
            $this->scrub($request->url),
            $attempt->number,
            $attempt->status,
            $this->scrubNullable($attempt->requestId),
            $attempt->cost,
            $attempt->durationMs,
            $this->scrubNullable($attempt->failure),
            $attempt->timings,
        ));
    }

    private function retrying(Request $request, Attempt $attempt, string $reason, float $wait): void
    {
        if ($this->events === null || $request->callId === null || ! $this->events->active()) {
            return;
        }
        $this->events->emit(new RetryScheduled($request->callId, $request->operation, $request->method, $this->scrub($request->url), $attempt->number, $reason, round($wait, 3), $attempt->status));
    }

    private function scrub(string $text): string
    {
        return $this->redactor === null ? $text : $this->redactor->scrub($text);
    }

    private function scrubNullable(?string $text): ?string
    {
        return $text === null ? null : $this->scrub($text);
    }

    /**
     * @param array{transport: int, rate: int, unavailable: int} $used
     *
     * @return array{0: 'transport'|'rate'|'unavailable'|null, 1: float|null}
     */
    private function classify(Response $response, Profile $profile, array $used): array
    {
        $status = $response->status;

        if ($status === 502 || $status === 504) {
            return $used['transport'] < $profile->transportRetries
                ? ['transport', $this->backoff($profile, $used['transport'] + 1)]
                : [null, null];
        }

        if ($status !== 429 && $status !== 503) {
            return [null, null];
        }

        $problem = $this->problem($response);
        $retryAfter = RetryAfter::seconds($response->headers, $problem?->retryAfterSeconds, $this->clock->now());

        if ($status === 429) {
            if ($problem !== null && $problem->slug !== 'rate-limit-exceeded') {
                return [null, null]; // quota-exceeded and anything unknown: not time-based
            }
            if ($problem !== null && $problem->layer !== null && ! in_array($problem->layer, self::RETRYABLE_RATE_LAYERS, true)) {
                return [null, null]; // daily / upstream / streams: never auto-wait
            }
            $wait = $retryAfter !== null ? (float) $retryAfter : $this->jitter(0.5, 1.0) * max(1.0, (float) (2 ** $used['rate']));

            return $used['rate'] < $profile->rateLimitRetries && $wait <= $profile->rateLimitMaxWait
                ? ['rate', $wait]
                : [null, null];
        }

        // 503: temporarily unavailable (with or without a problem body).
        $wait = $retryAfter !== null ? (float) $retryAfter : $this->backoff($profile, $used['unavailable'] + 1);

        return $used['unavailable'] < $profile->unavailableRetries && $wait <= $profile->unavailableMaxWait
            ? ['unavailable', $wait]
            : [null, null];
    }

    private function mayWait(Request $request, float $wait): bool
    {
        return $request->deadline === null || $request->deadline->allows($wait);
    }

    /** Exponential back-off with "equal jitter": between half and all of min(cap, base·2^(n-1)). */
    private function backoff(Profile $profile, int $n): float
    {
        $ceiling = min($profile->transportBackoffCap, $profile->transportBackoff * (2 ** ($n - 1)));

        return $ceiling * $this->jitter(0.5, 1.0);
    }

    private function jitter(float $min, float $max): float
    {
        // Randomizer::nextFloat() is PHP 8.3+; getInt() works on the 8.2 floor.
        return $min + ($max - $min) * ($this->random->getInt(0, 1_000_000) / 1_000_000);
    }

    private function problem(Response $response): ?Problem
    {
        if ($response->mediaType() !== 'application/problem+json') {
            return null;
        }
        $body = json_decode($response->body, true);

        return is_array($body) && ! array_is_list($body) ? Problem::fromArray($body) : null;
    }
}
