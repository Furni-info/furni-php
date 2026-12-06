<?php

declare(strict_types=1);

namespace Furni\Execution\Scheduling;

use Closure;
use Fiber;
use Throwable;

/**
 * One scheduled unit of work: a Fiber running a closure, in a {@see TaskGroup}.
 *
 * @internal
 */
final class Task
{
    /** @var Fiber<mixed, mixed, void, mixed> */
    public readonly Fiber $fiber;

    public bool $done = false;

    public mixed $result = null;

    public ?Throwable $error = null;

    /** The group this task is waiting for (nested `all()`), if any. */
    public ?TaskGroup $awaiting = null;

    public bool $cancelled = false;

    /** @var list<\Furni\Execution\ExecutionStep> every request this task (and its nested groups) made */
    public array $steps = [];

    /** @var array{deduplicated: int, skipped: int, fanOut: int, continuationPages: int} */
    public array $counts = ['deduplicated' => 0, 'skipped' => 0, 'fanOut' => 0, 'continuationPages' => 0];

    public function __construct(
        public readonly TaskGroup $group,
        public readonly int $index,
        Closure $work,
    ) {
        $this->fiber = new Fiber(function () use ($work): void {
            try {
                $this->result = $work();
            } catch (Throwable $e) {
                $this->error = $e;
            }
            $this->done = true;
        });
    }
}
