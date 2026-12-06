<?php

declare(strict_types=1);

namespace Furni\Execution;

/**
 * The raw product of executing a plan, before results are assembled.
 *
 * @internal
 */
final readonly class Outcome
{
    public function __construct(
        public Envelope $root,
        public ExecutionReport $report,
    ) {}
}
