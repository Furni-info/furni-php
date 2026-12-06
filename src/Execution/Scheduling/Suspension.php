<?php

declare(strict_types=1);

namespace Furni\Execution\Scheduling;

use Furni\Http\Request;

/**
 * What a task is waiting for when it suspends.
 *
 * @internal
 */
final readonly class Suspension
{
    private function __construct(
        public string $kind,
        public ?Request $request = null,
        public float $seconds = 0.0,
        public ?TaskGroup $group = null,
        public ?Flight $flight = null,
    ) {}

    /** Send this request (in the next batch). Resumed with a Response or a TransportException. */
    public static function dispatch(Request $request): self
    {
        return new self('dispatch', request: $request);
    }

    /** Wake after this many seconds (a retry back-off or budget pacing): never blocks other work. */
    public static function sleep(float $seconds): self
    {
        return new self('sleep', seconds: $seconds);
    }

    /** Wait for a nested group of tasks. */
    public static function await(TaskGroup $group): self
    {
        return new self('await', group: $group);
    }

    /** Wait for an identical in-flight request (coalescing). */
    public static function join(Flight $flight): self
    {
        return new self('join', flight: $flight);
    }
}
