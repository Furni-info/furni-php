<?php

declare(strict_types=1);

namespace Furni\Execution;

use Closure;
use Fiber;
use Furni\Exceptions\TransportException;
use Furni\Execution\Scheduling\Cancelled;
use Furni\Execution\Scheduling\DispatchExpired;
use Furni\Execution\Scheduling\Flight;
use Furni\Execution\Scheduling\Suspension;
use Furni\Execution\Scheduling\Task;
use Furni\Execution\Scheduling\TaskGroup;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Http\Transport;
use Furni\Support\Clock;
use Furni\Support\Sleeper;
use LogicException;
use SplObjectStorage;

/**
 * Runs independent tasks of one Runtime concurrently, in Fibers, over the existing transport.
 * Callers write ordinary synchronous code; nothing about Fibers is public.
 *
 * **Completion-driven mode** (the transport is an {@see \Furni\Http\AsyncTransport}, e.g. the
 * default Guzzle transport): requests start as soon as a task needs them and a slot is free (at
 * most `maxInFlight` in flight), and **each task resumes the moment its own response arrives**.
 * A fast request never waits for an unrelated slow one; a freed slot is used at once; a queued or
 * paced request fails at its own deadline (unsent), not when a slot frees. Deadlines, pacing and
 * timeout caps are applied at the moment each request starts. This is the default.
 *
 * **Batch mode** (a plain {@see Transport}, e.g. a custom or test transport) works in ticks.
 * Each tick:
 * 1. runs every runnable task until it finishes or suspends. A task suspends when its request
 *    reaches the transport, when it must wait (a retry back-off, budget pacing), when it awaits a
 *    nested group, or when it joins an identical in-flight request;
 * 2. sends up to `maxInFlight` ready requests in **one** `Transport::sendConcurrently()` call
 *    (with Guzzle: real concurrent HTTP over one connection pool), then resumes each task with its
 *    own response, in batch order. A batch never exceeds `maxInFlight`, so no request waits for a
 *    connection slot inside the transport: the rest wait here, where their deadlines are visible.
 *    **Immediately before dispatch** each request's deadline is checked again (a request whose
 *    budget ran out while it waited is never sent; its caller gets `DeadlineExceededException`)
 *    and its connect and request timeouts are capped to the time left;
 * 3. when nothing is ready, sleeps once until the earliest wake-up.
 *
 * A waiting task never blocks unrelated ready work: waits are timers, not sleeps.
 * Results are returned in input order however requests complete.
 *
 * **Pacing.** Before a batch goes out, each keyed request is checked against the
 * {@see BudgetPacer}: its learned (or default) cost must fit the estimated burst budget, minus what
 * requests already in flight have reserved. A request that does not fit is held back until the
 * budget refills (other requests still go), and reserves its cost once sent.
 * - The profile's `pacingMaxWait` is wall time per terminal operation (interactive: 2 s;
 *   background: unbounded). Once spent, requests go out anyway and the server decides.
 * - A wait never runs past the operation's deadline.
 * - Keyless requests (cost 0 by contract) are never paced, nor are daily or upstream limits:
 *   exhaustion there is the server's answer, never an automatic wait.
 *
 * **Failure (fail-fast).** When a task fails, no new work of its group is dispatched. A sibling
 * whose request was already answered is resumed normally first, so that response is fully
 * processed (rate-limit state, learned cost, cache, attempt accounting); it is stopped at its
 * **next** suspension, so it can start no retry, wait or follow-up request. Siblings that were
 * only waiting are cancelled at once (their `finally` blocks run). The first failure then
 * propagates. The scheduler holds no state afterwards, so the Runtime stays usable.
 *
 * **Recording.** Every request made inside a task (success or failure) and the enrichment
 * counters are recorded on that task, and rolled up into the task awaiting a nested group, so a
 * batch report ({@see run()}) accounts for all work whatever the callbacks return.
 *
 * **Nesting.** `all()` called from inside a task (a nested `concurrently()`, or an enriched
 * terminal inside a task) joins the running loop instead of starting another one: the calling task
 * awaits its child group. Nothing ever waits on itself, so this cannot deadlock.
 *
 * Only this scheduler's own Fibers are ever suspended. SDK calls made inside a user's own Fibers,
 * or outside any task, run synchronously exactly as before.
 *
 * @internal
 */
final class Scheduler implements Sleeper
{
    /** Pacing holds shorter than this are not worth a timer. */
    private const MIN_HOLD = 0.001;

    /** @var SplObjectStorage<Fiber<mixed, mixed, void, mixed>, Task> */
    private SplObjectStorage $tasks;

    private bool $looping = false;

    /** @var list<array{Task, mixed, bool}> task, resume value, throw? */
    private array $runnable = [];

    /** @var list<array{Task, Request}> */
    private array $pending = [];

    /** @var list<array{Task, float}> task, wake-up (monotonic seconds) */
    private array $sleeping = [];

    /** @var list<array{Task, Request, float}> requests held back by pacing, with their wake-up */
    private array $paced = [];

    /** @var SplObjectStorage<\Furni\Support\Deadline, float> when pacing started, per terminal operation */
    private SplObjectStorage $pacingStarted;

    private int $dispatches = 0;

    private int $batches = 0;

    /** The transport, when it reports completions one by one (completion-driven mode). */
    private readonly ?\Furni\Http\AsyncTransport $async;

    /** @var array<int, array{Task, float, \DateTimeImmutable}> ticket => task, reserved cost, sent at */
    private array $inFlight = [];

    public function __construct(
        private readonly Transport $transport,
        private readonly Clock $clock,
        private readonly Sleeper $sleeper,
        private readonly int $defaultMaxInFlight = 6,
        private readonly ?\Furni\RateLimit\BudgetPacer $pacer = null,
        private readonly ?\Furni\RateLimit\CostLedger $costs = null,
        private readonly ?\Furni\Events\Events $events = null,
    ) {
        $this->tasks = new SplObjectStorage();
        $this->pacingStarted = new SplObjectStorage();
        $this->async = $transport instanceof \Furni\Http\AsyncTransport && $transport->supportsAsync() ? $transport : null;
    }

    /**
     * Runs every task and returns their results in task order; the first failure propagates.
     *
     * @template T
     *
     * @param list<Closure(): T> $work
     * @param array{0: list<ExecutionStep>, 1: array{deduplicated: int, skipped: int, fanOut: int, continuationPages: int}}|null $recorded
     *        set to what the tasks recorded (also when the group fails)
     *
     * @return list<T>
     */
    public function all(array $work, ?array &$recorded = null): array
    {
        if ($work === []) {
            return [];
        }
        $group = new TaskGroup();
        // Work started inside an event listener stays diagnostic-silent in its tasks too.
        $silent = $this->events !== null && $this->events->suppressed();
        foreach ($work as $i => $closure) {
            $task = new Task($group, $i, $closure);
            $group->tasks[] = $task;
            $this->tasks[$task->fiber] = $task;
            $this->runnable[] = [$task, null, false];
            if ($silent) {
                $this->events->silence($task->fiber);
            }
        }

        if ($this->inTask()) {
            try {
                /** @var list<T> */
                return self::suspend(Suspension::await($group));
            } finally {
                $recorded = self::collect($group);
            }
        }
        if ($this->looping) {
            throw new LogicException('The scheduler is already running and this call is not inside one of its tasks.');
        }

        $this->looping = true;
        try {
            $this->loop($group);
        } finally {
            $this->looping = false;
            $this->reset();
            $recorded = self::collect($group);
        }

        /** @var list<T> */
        return $group->results();
    }

    /**
     * @return array{0: list<ExecutionStep>, 1: array{deduplicated: int, skipped: int, fanOut: int, continuationPages: int}}
     */
    private static function collect(TaskGroup $group): array
    {
        $steps = [];
        $counts = ['deduplicated' => 0, 'skipped' => 0, 'fanOut' => 0, 'continuationPages' => 0];
        foreach ($group->tasks as $task) {
            array_push($steps, ...$task->steps);
            foreach ($task->counts as $k => $v) {
                $counts[$k] += $v;
            }
        }

        return [$steps, $counts];
    }

    /**
     * Runs tasks like {@see all()}, and also returns what they recorded: every request's step and the
     * enrichment counters, plus the batches sent while this invocation ran.
     *
     * @template T
     *
     * @param list<Closure(): T> $work
     *
     * @return array{0: list<T>, 1: list<ExecutionStep>, 2: array{deduplicated: int, skipped: int, fanOut: int, continuationPages: int}, 3: int}
     */
    public function run(array $work): array
    {
        $before = $this->batches;
        $recorded = null;
        $results = $this->all($work, $recorded);
        [$steps, $counts] = $recorded ?? [[], ['deduplicated' => 0, 'skipped' => 0, 'fanOut' => 0, 'continuationPages' => 0]];

        return [$results, $steps, $counts, $this->batches - $before];
    }

    /** Records a request's accounting on the current task (no-op outside tasks). */
    public function record(ExecutionStep $step): void
    {
        $task = $this->current();
        if ($task !== null) {
            $task->steps[] = $step;
        }
    }

    /** Records enrichment counters on the current task (no-op outside tasks). */
    public function recordCounts(int $deduplicated, int $skipped, int $fanOut, int $continuationPages): void
    {
        $task = $this->current();
        if ($task !== null) {
            $task->counts['deduplicated'] += $deduplicated;
            $task->counts['skipped'] += $skipped;
            $task->counts['fanOut'] += $fanOut;
            $task->counts['continuationPages'] += $continuationPages;
        }
    }

    private function current(): ?Task
    {
        $fiber = Fiber::getCurrent();

        return $fiber !== null && isset($this->tasks[$fiber]) ? $this->tasks[$fiber] : null;
    }

    /** Whether the current code runs inside one of this scheduler's tasks. */
    public function inTask(): bool
    {
        $fiber = Fiber::getCurrent();

        return $fiber !== null && isset($this->tasks[$fiber]);
    }

    /** The transport step of the pipeline: suspends a task until its batch is sent; direct otherwise. */
    public function send(Request $request): Response
    {
        if (! $this->inTask()) {
            $this->dispatches++;

            return $this->transport->send($request);
        }
        $result = self::suspend(Suspension::dispatch($request));
        if ($result instanceof TransportException) {
            throw $result;
        }
        if (! $result instanceof Response) {
            throw new LogicException('A dispatch resumes with a response.');
        }

        return $result;
    }

    /** Retry back-offs and pacing: a timer inside a task (others keep working), a real sleep outside. */
    public function sleep(float $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }
        if (! $this->inTask()) {
            $this->sleeper->sleep($seconds);

            return;
        }
        self::suspend(Suspension::sleep($seconds));
    }

    /** Waits for an in-flight request (coalescing); returns once it settled. */
    public function join(Flight $flight): void
    {
        if (! $flight->settled) {
            self::suspend(Suspension::join($flight));
        }
    }

    /** Wakes every task that joined a flight, once it settled. */
    public function settle(Flight $flight): void
    {
        $flight->settled = true;
        foreach ($flight->waiters as $waiter) {
            $this->runnable[] = [$waiter, null, false];
        }
        $flight->waiters = [];
    }

    /** Physical transport dispatches since this Runtime started. */
    public function dispatches(): int
    {
        return $this->dispatches;
    }

    /** Transport batches sent since this Runtime started. */
    public function batches(): int
    {
        return $this->batches;
    }

    private function loop(TaskGroup $top): void
    {
        while (true) {
            while ($this->runnable !== []) {
                [$task, $value, $throw] = array_shift($this->runnable);
                $this->step($task, $value, $throw);
            }
            if ($top->isDone()) {
                return;
            }
            if ($this->async !== null) {
                $this->completionDriven();

                continue;
            }
            if ($this->pending !== []) {
                $before = count($this->runnable) + $this->dispatches + count($this->paced);
                $this->dispatchBatch();
                if (count($this->runnable) + $this->dispatches + count($this->paced) !== $before || $this->pending === []) {
                    continue;
                }
            }
            if ($this->sleeping !== [] || $this->paced !== []) {
                $this->wakeEarliest();

                continue;
            }

            throw new LogicException('Scheduler deadlock: every task is waiting and nothing can make progress.');
        }
    }

    /**
     * One step of completion-driven mode: expire waiting requests at their own deadlines, start
     * ready requests while slots are free, then wait for the next completion or timer, never
     * longer than the earliest wake-up or deadline.
     */
    private function completionDriven(): void
    {
        $this->expireWaiting();
        $this->startReady();
        if ($this->runnable !== []) {
            return;
        }
        if ($this->inFlight !== [] && $this->async !== null) {
            $wake = $this->nextWake();
            $timeout = $wake === INF ? 60.0 : max(0.0, $wake - $this->clock->monotonic());
            foreach ($this->async->poll($timeout) as $ticket => $result) {
                $this->complete($ticket, $result);
            }
            $this->wakeDue();

            return;
        }
        if ($this->sleeping !== [] || $this->paced !== [] || $this->pending !== []) {
            $wake = $this->nextWake();
            $delay = $wake - $this->clock->monotonic();
            if ($wake !== INF && $delay > 0) {
                $this->sleeper->sleep($delay);
            }
            $this->wakeDue();

            return;
        }

        throw new LogicException('Scheduler deadlock: every task is waiting and nothing can make progress.');
    }

    /** Starts pending requests while their profile's maxInFlight allows (completion-driven mode). */
    private function startReady(): void
    {
        $waiting = [];
        $started = 0;
        foreach ($this->pending as [$task, $request]) {
            if (count($this->inFlight) >= $this->maxInFlight([$request])) {
                $waiting[] = [$task, $request];

                continue;
            }
            $deadline = $request->deadline;
            if ($deadline !== null && $deadline->isExhausted()) {
                $this->runnable[] = [$task, new DispatchExpired('The operation\'s deadline passed before the request could be sent.'), true];

                continue;
            }
            $hold = $this->paceHold($request);
            if ($hold > 0.0) {
                $this->paced[] = [$task, $request, $this->clock->monotonic() + $hold];

                continue;
            }
            if ($deadline !== null && ! $deadline->isUnbounded()) {
                $request = $request->withTimeouts($deadline->cap($request->connectTimeout), $deadline->cap($request->timeout));
            }
            $cost = $this->costOf($request);
            $this->pacer?->reserve($cost);
            $ticket = ($this->async ?? throw new LogicException('not in completion-driven mode'))->start($request);
            $this->inFlight[$ticket] = [$task, $cost, $this->clock->now()];
            $this->dispatches++;
            $started++;
        }
        $this->pending = $waiting;
        if ($started > 0) {
            $this->batches++;
        }
    }

    /** A request completed: its task resumes now, whatever else is still in flight. */
    private function complete(int $ticket, Response|TransportException $result): void
    {
        if (! isset($this->inFlight[$ticket])) {
            return;
        }
        [$task, $cost, $sentAt] = $this->inFlight[$ticket];
        unset($this->inFlight[$ticket]);
        $this->pacer?->release($cost);
        $this->runnable[] = [$task, $result instanceof Response ? self::recorded($result)->withTiming($sentAt, $this->clock->now()) : $result, false];
    }

    /**
     * A response as a task may hold it: its request without credentials. A task is resumed with this
     * value, and the resuming frame's argument is part of the trace of anything the task throws
     * next, so the credentialed request as sent never crosses into it (the header middleware
     * replaces it with the record on the way up anyway).
     */
    private static function recorded(Response $response): Response
    {
        return $response->request === null ? $response : $response->withRequest($response->request->withoutHeader('Authorization')->forRecord());
    }

    /** Waiting (queued or paced) requests whose operation's deadline passed fail now, unsent. */
    private function expireWaiting(): void
    {
        $keep = [];
        foreach ($this->pending as [$task, $request]) {
            if ($request->deadline !== null && $request->deadline->isExhausted()) {
                $this->runnable[] = [$task, new DispatchExpired('The operation\'s deadline passed while the request waited to be sent.'), true];
            } else {
                $keep[] = [$task, $request];
            }
        }
        $this->pending = $keep;
        $held = [];
        foreach ($this->paced as [$task, $request, $at]) {
            if ($request->deadline !== null && $request->deadline->isExhausted()) {
                $this->runnable[] = [$task, new DispatchExpired('The operation\'s deadline passed while the request was held by pacing.'), true];
            } else {
                $held[] = [$task, $request, $at];
            }
        }
        $this->paced = $held;
    }

    /** The earliest timer, pacing wake-up or waiting request's deadline (monotonic), or INF. */
    private function nextWake(): float
    {
        $now = $this->clock->monotonic();
        $wake = INF;
        foreach ($this->sleeping as [, $at]) {
            $wake = min($wake, $at);
        }
        foreach ($this->paced as [, $request, $at]) {
            $wake = min($wake, $at, self::expiry($request, $now));
        }
        foreach ($this->pending as [, $request]) {
            $wake = min($wake, self::expiry($request, $now));
        }

        return $wake;
    }

    private static function expiry(Request $request, float $now): float
    {
        $remaining = $request->deadline?->remaining();

        // Wake once the deadline counts as exhausted (strictly inside the exhaustion margin).
        return $remaining === null ? INF : $now + max(0.0, $remaining - \Furni\Support\Deadline::EXHAUSTED_BELOW / 2);
    }

    /** Wakes timers and pacing holds that are due. */
    private function wakeDue(): void
    {
        $now = $this->clock->monotonic();
        $still = [];
        foreach ($this->sleeping as [$task, $at]) {
            if ($at <= $now + 1e-9) {
                $this->runnable[] = [$task, null, false];
            } else {
                $still[] = [$task, $at];
            }
        }
        $this->sleeping = $still;
        $held = [];
        foreach ($this->paced as [$task, $request, $at]) {
            if ($at <= $now + 1e-9) {
                $this->pending[] = [$task, $request];
            } else {
                $held[] = [$task, $request, $at];
            }
        }
        $this->paced = $held;
        $this->expireWaiting();
    }

    private function dispatchBatch(): void
    {
        $batch = [];
        $reserved = [];
        $waiting = [];
        $limit = PHP_INT_MAX;
        foreach ($this->pending as [$task, $request]) {
            $limit = min($limit, $this->maxInFlight([$request]));
            if (count($batch) >= $limit) {
                $waiting[] = [$task, $request]; // no hidden queue in the transport: it waits here

                continue;
            }
            // Immediately before dispatch: the budget as it is now, not as it was when queued.
            $deadline = $request->deadline;
            if ($deadline !== null && $deadline->isExhausted()) {
                $this->runnable[] = [$task, new DispatchExpired('The operation\'s deadline passed before the request could be sent.'), true];

                continue;
            }
            $hold = $this->paceHold($request);
            if ($hold > 0.0) {
                $this->paced[] = [$task, $request, $this->clock->monotonic() + $hold];

                continue;
            }
            if ($deadline !== null && ! $deadline->isUnbounded()) {
                $request = $request->withTimeouts($deadline->cap($request->connectTimeout), $deadline->cap($request->timeout));
            }
            $cost = $this->costOf($request);
            $this->pacer?->reserve($cost);
            $reserved[] = $cost;
            $batch[] = [$task, $request];
        }
        $this->pending = $waiting;
        if ($batch === []) {
            return;
        }

        $requests = array_map(static fn(array $p): Request => $p[1], $batch);
        $sentAt = $this->clock->now();
        try {
            $results = $this->transport->sendConcurrently($requests, count($requests));
        } finally {
            // Answered (or failed): the responses' own headers now describe the budget.
            $this->pacer?->release(array_sum($reserved));
        }
        $this->dispatches += count($requests);
        $this->batches++;
        $receivedAt = $this->clock->now();
        foreach ($batch as $i => [$task]) {
            $result = $results[$i] ?? TransportException::failed($requests[$i], 'The transport returned no result.');
            // The real dispatch time (a paced request entered the pipeline earlier than it was sent).
            $this->runnable[] = [$task, $result instanceof Response ? self::recorded($result)->withTiming($sentAt, $receivedAt) : $result, false];
        }
    }

    /** Seconds to hold a request back so its cost fits the burst budget (0: send now). */
    private function paceHold(Request $request): float
    {
        if ($this->pacer === null || ! $request->requiresKey) {
            return 0.0;
        }
        $delay = $this->pacer->delayFor((int) ceil($this->costOf($request)));
        if ($delay <= 0.0) {
            return 0.0;
        }
        $now = $this->clock->monotonic();
        $allowance = $request->profile?->pacingMaxWait; // null: pace as long as needed
        if ($allowance !== null) {
            $deadline = $request->deadline;
            $started = $now;
            if ($deadline !== null) {
                if (! isset($this->pacingStarted[$deadline])) {
                    $this->pacingStarted[$deadline] = $now;
                }
                $started = $this->pacingStarted[$deadline];
            }
            $allowance -= $now - $started;
            if ($allowance <= 0.0) {
                return 0.0; // the operation's pacing allowance is spent: send, the server decides
            }
            $delay = min($delay, $allowance);
        }
        $remaining = $request->deadline?->remaining();
        if ($remaining !== null) {
            $delay = min($delay, max(0.0, $remaining - \Furni\Support\Deadline::MIN_ATTEMPT));
        }

        // A hold too short to matter (or to measure) is no hold: send now. This also guarantees
        // progress as a deadline approaches.
        return $delay >= self::MIN_HOLD ? $delay : 0.0;
    }

    private function costOf(Request $request): float
    {
        return $request->requiresKey && $this->costs !== null && $request->operation !== null
            ? (float) $this->costs->expected(\Furni\RateLimit\CostLedger::keyForUrl($request->operation, $request->url))
            : 0.0;
    }

    private function wakeEarliest(): void
    {
        $earliest = INF;
        foreach ($this->sleeping as [, $at]) {
            $earliest = min($earliest, $at);
        }
        foreach ($this->paced as [, , $at]) {
            $earliest = min($earliest, $at);
        }
        $delay = $earliest - $this->clock->monotonic();
        if ($delay > 0) {
            $this->sleeper->sleep($delay);
        }
        $now = max($this->clock->monotonic(), $earliest);
        $still = [];
        foreach ($this->sleeping as [$task, $at]) {
            if ($at <= $now + 1e-9) {
                $this->runnable[] = [$task, null, false];
            } else {
                $still[] = [$task, $at];
            }
        }
        $this->sleeping = $still;
        $held = [];
        foreach ($this->paced as [$task, $request, $at]) {
            if ($at <= $now + 1e-9) {
                $this->pending[] = [$task, $request];
            } else {
                $held[] = [$task, $request, $at];
            }
        }
        $this->paced = $held;
    }

    private function step(Task $task, mixed $value, bool $throw): void
    {
        if ($task->done) {
            return;
        }
        $fiber = $task->fiber;
        if (! $fiber->isStarted()) {
            $suspension = $fiber->start();
        } elseif ($throw && $value instanceof \Throwable) {
            $suspension = $fiber->throw($value);
        } else {
            $suspension = $fiber->resume($value);
        }

        if ($fiber->isTerminated()) {
            $this->finished($task);

            return;
        }
        if (! $suspension instanceof Suspension) {
            throw new LogicException('A scheduler task suspended without saying why.');
        }

        if ($task->cancelled && $suspension->kind !== 'await') {
            // Fail-fast: a cancelled task may finish processing what it already received, but it
            // cannot send, wait or join anything new.
            $this->runnable[] = [$task, new Cancelled('Cancelled after a sibling task failed.'), true];

            return;
        }
        if ($task->cancelled) {
            foreach (($suspension->group ?? new TaskGroup())->tasks as $child) {
                $this->cancel($child);
            }
        }

        match ($suspension->kind) {
            'dispatch' => $this->pending[] = [$task, $suspension->request ?? throw new LogicException('dispatch without a request')],
            'sleep' => $this->sleeping[] = [$task, $this->clock->monotonic() + $suspension->seconds],
            'await' => $this->awaitGroup($task, $suspension->group ?? throw new LogicException('await without a group')),
            'join' => $this->joinFlight($task, $suspension->flight ?? throw new LogicException('join without a flight')),
            default => throw new LogicException("Unknown suspension {$suspension->kind}."),
        };
    }

    private function awaitGroup(Task $task, TaskGroup $group): void
    {
        $task->awaiting = $group;
        $group->waiter = $task;
        if ($group->isDone()) {
            $this->resumeWaiter($group);
        }
    }

    private function joinFlight(Task $task, Flight $flight): void
    {
        if ($flight->settled) {
            $this->runnable[] = [$task, null, false];

            return;
        }
        $flight->waiters[] = $task;
    }

    private function finished(Task $task): void
    {
        unset($this->tasks[$task->fiber]);
        $this->events?->release($task->fiber);
        $group = $task->group;
        if ($task->error !== null && ! $task->error instanceof Cancelled && $group->failure === null) {
            $group->failure = $task->error;
            foreach ($group->tasks as $sibling) {
                if (! $sibling->done) {
                    $this->cancel($sibling);
                }
            }
        }
        if ($group->isDone()) {
            $this->resumeWaiter($group);
        }
    }

    /** Fail-fast: a sibling that has not finished is abandoned at its suspension point. */
    private function cancel(Task $task): void
    {
        if ($task->cancelled) {
            return;
        }
        $task->cancelled = true;
        if (! $task->fiber->isStarted()) {
            // Never ran: nothing to unwind.
            $this->runnable = array_values(array_filter($this->runnable, static fn(array $r): bool => $r[0] !== $task));
            $task->done = true;
            $task->error = new Cancelled('Cancelled before it started.');
            unset($this->tasks[$task->fiber]);
            $this->events?->release($task->fiber);
            // It never runs, so nothing else will report it done: a parent awaiting its group
            // must be resumed here, or the batch would wait on it forever.
            if ($task->group->isDone()) {
                $this->resumeWaiter($task->group);
            }

            return;
        }
        if ($task->awaiting !== null) {
            foreach ($task->awaiting->tasks as $child) {
                if (! $child->done) {
                    $this->cancel($child);
                }
            }

            return; // resumed (with the group's outcome) once its children are done
        }
        foreach ($this->inFlight as [$flying]) {
            if ($flying === $task) {
                // Its request is on the wire: its response will still be processed when it
                // arrives; the task is stopped at its next suspension.
                return;
            }
        }
        foreach ($this->runnable as $entry) {
            if ($entry[0] === $task && ! $entry[2]) {
                // Its request was already answered: let it process that response (accounting, rate
                // state, cache); it is stopped at its next suspension.
                return;
            }
        }
        $this->pending = array_values(array_filter($this->pending, static fn(array $p): bool => $p[0] !== $task));
        $this->paced = array_values(array_filter($this->paced, static fn(array $p): bool => $p[0] !== $task));
        $this->sleeping = array_values(array_filter($this->sleeping, static fn(array $s): bool => $s[0] !== $task));
        $this->runnable = array_values(array_filter($this->runnable, static fn(array $r): bool => $r[0] !== $task));
        $this->runnable[] = [$task, new Cancelled('Cancelled after a sibling task failed.'), true];
    }

    private function resumeWaiter(TaskGroup $group): void
    {
        $waiter = $group->waiter;
        if ($waiter === null) {
            return;
        }
        $group->waiter = null;
        $waiter->awaiting = null;
        [$steps, $counts] = self::collect($group);
        array_push($waiter->steps, ...$steps);
        foreach ($counts as $k => $v) {
            $waiter->counts[$k] += $v;
        }
        $this->runnable[] = match (true) {
            // A waiter cancelled while it waited (fail-fast in its own group) is unwound, never
            // handed results to carry on with.
            $waiter->cancelled => [$waiter, new Cancelled('Cancelled after a sibling task failed.'), true],
            $group->failure !== null => [$waiter, $group->failure, true],
            default => [$waiter, $group->results(), false],
        };
    }

    /** @param list<Request> $requests */
    private function maxInFlight(array $requests): int
    {
        // The strictest profile in the batch wins: nobody's concurrency bound is exceeded.
        $limit = $this->defaultMaxInFlight;
        foreach ($requests as $request) {
            if ($request->profile !== null) {
                $limit = min($limit, $request->profile->maxInFlight);
            }
        }

        return max(1, $limit);
    }

    /** Drops any task left over (after a failure) so nothing leaks into the next call. */
    private function reset(): void
    {
        foreach ([...array_column($this->pending, 0), ...array_column($this->sleeping, 0), ...array_column($this->paced, 0), ...array_column($this->inFlight, 0)] as $task) {
            if (! $task->done && $task->fiber->isSuspended()) {
                try {
                    $task->fiber->throw(new Cancelled('The scheduler stopped.'));
                } catch (\Throwable) {
                }
            }
        }
        $this->runnable = [];
        $this->pending = [];
        $this->sleeping = [];
        $this->paced = [];
        $this->inFlight = [];       // late completions of abandoned tickets are ignored
        $this->tasks = new SplObjectStorage();
        $this->pacingStarted = new SplObjectStorage();
    }

    private static function suspend(Suspension $suspension): mixed
    {
        return Fiber::suspend($suspension);
    }
}
