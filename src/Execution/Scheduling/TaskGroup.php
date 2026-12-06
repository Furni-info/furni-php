<?php

declare(strict_types=1);

namespace Furni\Execution\Scheduling;

use Throwable;

/**
 * The tasks of one `all()` call: results in input order, fail-fast on the first error.
 *
 * @internal
 */
final class TaskGroup
{
    /** @var list<Task> */
    public array $tasks = [];

    public ?Throwable $failure = null;

    /** The task waiting for this group (a nested `all()`), or null at the top level. */
    public ?Task $waiter = null;

    public function isDone(): bool
    {
        foreach ($this->tasks as $task) {
            if (! $task->done) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<mixed> results in task order
     *
     * @throws Throwable the first failure
     */
    public function results(): array
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return array_map(static fn(Task $t): mixed => $t->result, $this->tasks);
    }
}
