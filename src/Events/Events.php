<?php

declare(strict_types=1);

namespace Furni\Events;

use Fiber;
use Psr\Log\LoggerInterface;
use Throwable;
use WeakMap;

/**
 * The client's diagnostic events: `$client->events()`. Shared by every context derived from the
 * client (`hotel()`, `withProfile()`, `withCache()`, `raw()`).
 *
 * ```php
 * $client->events()->listen(function (Event $e): void {
 *     if ($e instanceof RequestFinished) {
 *         $metrics->timing('furni.request', $e->durationMs, ['op' => $e->operation, 'cache' => $e->cache->value]);
 *     }
 * });
 * ```
 *
 * **Delivery.** Listeners are called synchronously, in the order they were added, while the SDK
 * call is running; the event is emitted when the stage it describes completes. Nothing is queued
 * or sent anywhere.
 *
 * **Passive by design.** Listening changes nothing the SDK does: no extra request, retry, wait or
 * reordering. With no listener and no logger, no event object is even built.
 *
 * **A listener that throws** does not affect the SDK call: its exception is caught, the result (or
 * the SDK's own exception) is returned as if nothing happened, the remaining listeners still run,
 * and the failure is reported once to the configured logger at `error` level. A logger that
 * throws is ignored, so a failure can never recurse. Test your listeners directly.
 *
 * **Re-entrancy.** Events caused by SDK work started *inside* a listener are not delivered, to any
 * listener or to the logger, so a listener that fetches something cannot trigger itself forever.
 * This covers direct calls and concurrent groups the listener starts (`concurrently()`,
 * enrichment): their tasks inherit the suppression, and so do the groups those tasks start. The
 * work itself runs normally. Unrelated tasks running at the same time keep their events, and the
 * suppression ends with the listener's work, whether it succeeded, failed or was cancelled.
 */
final class Events
{
    /** @var list<callable(Event): mixed> */
    private array $listeners = [];

    private bool $dispatchingOutsideFibers = false;

    /** @var WeakMap<object, true> fibers currently inside a listener */
    private WeakMap $dispatchingFibers;

    /** @var WeakMap<object, true> scheduler task fibers started from inside a listener */
    private WeakMap $quietFibers;

    /** @internal */
    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
        $this->dispatchingFibers = new WeakMap();
        $this->quietFibers = new WeakMap();
    }

    /**
     * Adds a listener for every event. Use `instanceof` to pick the ones you need.
     *
     * @param callable(Event): mixed $listener
     */
    public function listen(callable $listener): void
    {
        $this->listeners[] = $listener;
    }

    /**
     * Removes a listener added with {@see listen()} (the same callable).
     *
     * @param callable(Event): mixed $listener
     */
    public function forget(callable $listener): void
    {
        $this->listeners = array_values(array_filter($this->listeners, static fn(callable $l): bool => $l !== $listener));
    }

    /** @internal Whether anyone would receive an event (so the SDK may skip building one). */
    public function active(): bool
    {
        return $this->listeners !== [];
    }

    /** @internal */
    public function emit(Event $event): void
    {
        if ($this->listeners === [] || $this->suppressed()) {
            return;
        }
        $this->enter(true);
        try {
            foreach ($this->listeners as $listener) {
                try {
                    $listener($event);
                } catch (\Furni\Execution\Scheduling\Cancelled $e) {
                    // Not a listener failure: the scheduler is abandoning this task (fail-fast).
                    throw $e;
                } catch (Throwable $e) {
                    $this->reportFailure($event, $e);
                }
            }
        } finally {
            $this->enter(false);
        }
    }

    private function reportFailure(Event $event, Throwable $e): void
    {
        if ($this->logger === null) {
            return;
        }
        try {
            $this->logger->error('A Furni SDK event listener threw while handling {event}; the SDK call was not affected.', [
                'event' => $event::name(),
                'call' => $event->call,
                'listenerError' => $e::class,
            ]);
        } catch (Throwable) {
            // Diagnostics must never break the call they describe.
        }
    }

    /**
     * @internal Whether the current execution context is diagnostic-silent: inside a listener, or
     * a scheduler task started (directly or through its ancestors) from inside one.
     */
    public function suppressed(): bool
    {
        $fiber = Fiber::getCurrent();

        return $fiber === null ? $this->dispatchingOutsideFibers : isset($this->dispatchingFibers[$fiber]) || isset($this->quietFibers[$fiber]);
    }

    /**
     * @internal Marks a scheduler task as started from a suppressed context. Released by the
     * scheduler when the task ends (and dropped automatically if the fiber is destroyed).
     *
     * @param Fiber<mixed, mixed, void, mixed> $fiber
     */
    public function silence(Fiber $fiber): void
    {
        $this->quietFibers[$fiber] = true;
    }

    /**
     * @internal
     *
     * @param Fiber<mixed, mixed, void, mixed> $fiber
     */
    public function release(Fiber $fiber): void
    {
        unset($this->quietFibers[$fiber]);
    }

    /** @internal How many tasks are silenced right now (for tests: 0 between calls). */
    public function silencedTasks(): int
    {
        return count($this->quietFibers);
    }

    private function enter(bool $inside): void
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            $this->dispatchingOutsideFibers = $inside;
        } elseif ($inside) {
            $this->dispatchingFibers[$fiber] = true;
        } else {
            unset($this->dispatchingFibers[$fiber]);
        }
    }
}
