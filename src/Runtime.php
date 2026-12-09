<?php

declare(strict_types=1);

namespace Furni;

use Furni\Cache\CacheMode;
use Furni\Cache\CacheStore;
use Furni\Cache\MemoryStore;
use Furni\Diagnostics\RepeatDetector;
use Furni\Events\Events;
use Furni\Events\LogEvents;
use Furni\Events\RequestFailed;
use Furni\Events\RequestFinished;
use Furni\Execution\Envelope;
use Furni\Execution\Middleware\Authenticate;
use Furni\Execution\Middleware\Cache;
use Furni\Execution\Middleware\DefaultHeaders;
use Furni\Execution\Middleware\Retry;
use Furni\Execution\Middleware\TrackRateLimits;
use Furni\Execution\Pipeline;
use Furni\Execution\RequestFactory;
use Furni\Execution\ResponseDecoder;
use Furni\Http\GuzzleTransport;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;
use Furni\Http\UserAgent;
use Furni\Operations\Operation;
use Furni\Operations\Operations;
use Furni\RateLimit\BudgetPacer;
use Furni\RateLimit\CostLedger;
use Furni\RateLimit\RateLimitState;
use Furni\Support\Clock;
use Furni\Support\Deadline;
use Furni\Support\Redactor;
use Furni\Support\Sleeper;
use Furni\Support\SystemClock;
use Furni\Support\SystemSleeper;
use Psr\Log\LoggerInterface;
use Random\Randomizer;

/**
 * The shared, stateful machinery behind a client and every context derived from it: transport,
 * pipeline, rate-limit state, cost ledger, cache store, clock, sleeper, scheduler and events.
 * Contexts are immutable views over one Runtime.
 *
 * Pipeline, outermost first: Cache → Coalesce → Retry → TrackRateLimits → Authenticate →
 * DefaultHeaders → transport (through the scheduler, which batches concurrent tasks' requests). The cache is outermost so a fresh hit touches nothing else (no attempt, no rate-limit
 * update, no cost); Retry is outside tracking so every attempt, including a retried 429, updates
 * the rate state.
 *
 * @internal
 */
final class Runtime
{
    public readonly Transport $transport;

    public readonly RequestFactory $requests;

    public readonly RateLimitState $rateLimits;

    public readonly CostLedger $costs;

    public readonly BudgetPacer $pacer;

    public readonly Clock $clock;

    public readonly Sleeper $sleeper;

    public readonly CacheStore $cache;

    public readonly Execution\Scheduler $scheduler;

    public readonly Execution\Middleware\Coalesce $coalescing;

    public readonly Events $events;

    public readonly Redactor $redactor;

    private readonly ?RepeatDetector $repeats;

    private int $calls = 0;

    /** Jitter for back-offs (seedable in tests). */
    public readonly Randomizer $random;

    /** The pipeline's own header stages, reused to open streams exactly as requests are sent. */
    private readonly Execution\Middleware\Authenticate $authenticate;

    private readonly Execution\Middleware\DefaultHeaders $defaultHeaders;

    private readonly Pipeline $pipeline;

    public function __construct(
        public readonly Config $config,
        ?Transport $transport = null,
        ?Clock $clock = null,
        ?Sleeper $sleeper = null,
        ?Randomizer $random = null,
        ?CacheStore $cache = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->redactor = new Redactor($config);
        $this->events = new Events($logger);
        if ($logger !== null) {
            $this->events->listen(new LogEvents($logger));
        }
        $this->repeats = $config->repeatedRequests === null ? null : new RepeatDetector($config->repeatedRequests, $this->clock, $this->redactor);
        $this->sleeper = $sleeper ?? new SystemSleeper();
        $this->transport = $transport ?? new GuzzleTransport(
            $config->connectTimeout ?? $config->profile->connectTimeout,
            $config->timeout ?? $config->profile->timeout,
        );
        $this->requests = new RequestFactory($config->baseUrl);
        $this->rateLimits = new RateLimitState();
        $this->costs = new CostLedger();
        $this->pacer = new BudgetPacer($this->rateLimits, $this->clock);
        $this->cache = $cache ?? new MemoryStore();
        $this->random = $random ?? new Randomizer();
        $this->authenticate = new Authenticate($config->apiKey, $config->baseUrl);
        $this->defaultHeaders = new DefaultHeaders(UserAgent::build($config->appName), $config->headers, $config->baseUrl);
        $this->scheduler = new Execution\Scheduler($this->transport, $this->clock, $this->sleeper, $config->profile->maxInFlight, $this->pacer, $this->costs, $this->events);
        $this->coalescing = new Execution\Middleware\Coalesce($this->scheduler);
        $this->pipeline = new Pipeline(new Execution\ScheduledTransport($this->scheduler, $this->transport), [
            new Cache($this->cache, $this->clock, $config->hasApiKey(), self::partition($config), $config->cacheRetention, $config->erasedSubjects),
            $this->coalescing,
            // Retry waits go through the scheduler: a timer inside a task, a real sleep outside one.
            new Retry($config->profile, $this->clock, $this->scheduler, $this->random, $this->events, $this->redactor),
            new TrackRateLimits($this->rateLimits, $this->costs, $this->clock),
            $this->authenticate,
            $this->defaultHeaders,
        ]);
    }

    /**
     * Executes one operation and decodes its envelope, within the profile's wall budget.
     *
     * @param array<string, string|int> $pathParams
     * @param array<string, mixed>      $query
     */
    public function call(Operation|string $operation, array $pathParams = [], array $query = [], ?Profile $profile = null, ?Deadline $deadline = null, ?CacheMode $cache = null): Envelope
    {
        $operation = is_string($operation) ? Operations::get($operation) : $operation;
        $request = $this->requests->build($operation, $pathParams, $query);

        return ResponseDecoder::envelope($this->send($request, $profile, $deadline, $cache), $this->redactor);
    }

    /**
     * Sends a request through the pipeline with a profile, deadline and cache mode attached.
     */
    public function send(Request $request, ?Profile $profile = null, ?Deadline $deadline = null, ?CacheMode $cache = null): Response
    {
        $profile ??= $request->profile ?? $this->config->profile;
        $request = $request->withExecution($profile, $deadline ?? $request->deadline ?? $this->deadline($profile), $cache ?? $request->cacheMode);
        if ($this->config->connectTimeout !== null || $this->config->timeout !== null) {
            $request = $request->withTimeouts($this->config->connectTimeout, $this->config->timeout);
        }

        // Every SDK request, typed or raw, passes here: record its accounting on the current
        // scheduler task (a no-op outside tasks), success or failure, whatever the caller returns.
        // The diagnostic events of the logical request are emitted here too, from the very same
        // step, so events and execution() always agree.
        $observed = $this->events->active() || $this->repeats !== null;
        $call = $observed ? 'c'.(++$this->calls) : null;
        $request = $request->withCall($call);
        $started = $observed ? $this->clock->monotonic() : 0.0;
        try {
            $response = $this->pipeline->send($request);
        } catch (\Throwable $e) {
            $failed = Execution\Executor::failedStep($request->operation, $e);
            if ($failed !== null) {
                $this->scheduler->record($failed);
            }
            if ($call !== null && ! $e instanceof Execution\Scheduling\Cancelled) {
                $this->failed($call, $request, $e, $failed, $started);
            }

            throw $e;
        }
        $step = Execution\Executor::step($request->operation, new \Furni\Http\ResponseInfo($response));
        $this->scheduler->record($step);
        if ($call !== null) {
            $this->finished($call, $request, $step, $started);
        }

        return $response;
    }

    private function finished(string $call, Request $request, Execution\ExecutionStep $step, float $started): void
    {
        $url = $this->redactor->scrub($request->url);
        $dispatched = $step->dispatched();
        if ($this->events->active()) {
            $this->events->emit(new RequestFinished(
                $call,
                $request->operation,
                $request->method,
                $url,
                $step->status,
                $step->cache ?? \Furni\Cache\CacheStatus::NotCacheable,
                $dispatched,
                $dispatched === 0 ? 0 : $step->cost,
                $step->coalesced,
                $this->redactor->scrubNullable($step->requestId),
                $this->redactor->scrubNullable($step->sharedRequestId),
                round(($this->clock->monotonic() - $started) * 1000, 3),
            ));
        }
        $warning = $this->repeats?->observe($request, $step, $call, $url);
        if ($warning !== null) {
            $this->events->emit($warning);
        }
    }

    private function failed(string $call, Request $request, \Throwable $e, ?Execution\ExecutionStep $step, float $started): void
    {
        if (! $this->events->active()) {
            return;
        }
        $dispatched = $step?->dispatched() ?? 0;
        $this->events->emit(new RequestFailed(
            $call,
            $request->operation,
            $request->method,
            $this->redactor->scrub($request->url),
            substr((string) strrchr('\\'.$e::class, '\\'), 1),
            $this->redactor->scrub($e->getMessage()),
            $step === null || $step->status === 0 ? null : $step->status,
            $dispatched,
            $step === null || $dispatched === 0 ? 0 : $step->cost,
            round(($this->clock->monotonic() - $started) * 1000, 3),
        ));
    }

    /**
     * The cache partition: none by default (keyed Furni.info data is public). With
     * `partitionCacheByKey`, a one-way digest of the key, which is then hashed into every cache key:
     * nothing stored can reveal the key.
     */
    private static function partition(Config $config): string
    {
        return $config->partitionCacheByKey && $config->apiKey !== null
            ? 'key:'.hash('sha256', 'furni-php:partition|'.$config->apiKey->reveal())
            : '';
    }

    /** The wall budget of one terminal operation under a profile. */
    public function deadline(Profile $profile): Deadline
    {
        return Deadline::after($this->clock, $profile->wallBudget);
    }
}
