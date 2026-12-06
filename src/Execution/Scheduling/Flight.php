<?php

declare(strict_types=1);

namespace Furni\Execution\Scheduling;

use Furni\Http\Response;
use Furni\Support\Deadline;
use Throwable;

/**
 * One in-flight request others may join (coalescing). Settles exactly once: with the leader's
 * response, its failure, or as abandoned (the leader was cancelled); joiners of an abandoned
 * flight make their own request.
 *
 * @internal
 */
final class Flight
{
    public ?Response $response = null;

    public ?Throwable $failure = null;

    public bool $settled = false;

    public bool $abandoned = false;

    /** @var list<Task> */
    public array $waiters = [];

    public function __construct(
        public readonly string $key,
        public readonly ?Deadline $deadline,
    ) {}

    /**
     * A joiner may wait for this flight only if the leader will finish (or fail) within the joiner's
     * own deadline: the leader's remaining budget must not exceed the joiner's.
     */
    public function acceptsDeadline(?Deadline $joiner): bool
    {
        $leader = $this->deadline?->remaining();
        $mine = $joiner?->remaining();

        return $mine === null || ($leader !== null && $leader <= $mine);
    }
}
