<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use DateTimeImmutable;
use RuntimeException;

/**
 * `snapshot()` walked the collection `restarts + 1` times and `meta.freshness.as_of` moved during
 * every walk, so no consistent set was assembled. Nothing partial is returned. Retry later, raise
 * `maxRestarts`, or walk with `stream()` and accept a position-based walk.
 */
final class SnapshotUnstableException extends RuntimeException implements FurniException
{
    /**
     * @param list<list<DateTimeImmutable>> $asOfs every walk's page stamps, in order
     */
    public function __construct(
        string $message,
        private readonly int $restarts,
        private readonly array $asOfs,
    ) {
        parent::__construct($message);
    }

    public function restarts(): int
    {
        return $this->restarts;
    }

    /** @return list<list<DateTimeImmutable>> each walk's `meta.freshness.as_of` per page */
    public function asOfs(): array
    {
        return $this->asOfs;
    }
}
