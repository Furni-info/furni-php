<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Furni\Execution\Attempt;
use Furni\Http\ResponseInfo;
use RuntimeException;

/**
 * The operation's wall budget (its profile's `wallBudget`) ran out before an attempt that was due
 * could be sent. Nothing is dispatched once the budget is exhausted.
 *
 * When at least one attempt was made, the last answer is kept: {@see lastResponse()} for an HTTP
 * answer (e.g. a 429 that was about to be retried), {@see lastFailure()} for a transport failure.
 *
 * When a retry is possible but its wait would not leave time for another attempt, no wait is
 * started and the last answer itself surfaces as its usual exception (e.g.
 * RateLimitExceededException): the server's own answer is more useful than a budget error. This
 * exception is for exhaustion *at the moment an attempt is due*.
 */
final class DeadlineExceededException extends RuntimeException implements FurniException
{
    public function __construct(
        private readonly ?float $budgetSeconds,
        private readonly int $attempts,
        private readonly ?ResponseInfo $lastResponse = null,
        private readonly ?TransportException $lastFailure = null,
        /** @var list<Attempt> */
        private readonly array $attemptLog = [],
    ) {
        $last = match (true) {
            $lastResponse !== null => sprintf(' The last answer was HTTP %d%s.', $lastResponse->status(), $lastResponse->requestId() === null ? '' : " [request {$lastResponse->requestId()}]"),
            $lastFailure !== null => ' The last attempt failed: '.$lastFailure->getMessage(),
            default => '',
        };

        parent::__construct(sprintf(
            'The operation\'s time budget%s is exhausted; %s.%s',
            $budgetSeconds === null ? '' : sprintf(' of %.3g s', $budgetSeconds),
            $attempts === 0 ? 'no request was sent' : sprintf('no further request was sent after %d attempt(s)', $attempts),
            $last,
        ));
    }

    public function budgetSeconds(): ?float
    {
        return $this->budgetSeconds;
    }

    /** Attempts made before the budget ran out. */
    public function attempts(): int
    {
        return $this->attempts;
    }

    /** @return list<Attempt> the attempts made before the budget ran out */
    public function attemptLog(): array
    {
        return $this->attemptLog;
    }

    public function lastResponse(): ?ResponseInfo
    {
        return $this->lastResponse;
    }

    public function lastFailure(): ?TransportException
    {
        return $this->lastFailure;
    }
}
