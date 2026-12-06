<?php

declare(strict_types=1);

namespace Furni\Erasures;

use DateTimeImmutable;

/**
 * One `sync()` run: how many notices the callback handled, the cursor to persist, and whether notices
 * may have been missed.
 */
final readonly class ErasureSyncResult
{
    public function __construct(
        public int $processed,
        /** Persist it (`(string) $cursor`) and pass it to the next run. */
        public ErasureCursor $cursor,
        /**
         * True when the stored cursor is older than the server's retention (`410 retention-exceeded`):
         * notices may have been missed. Recover as the contract says: re-check the Habbos you store
         * (an erased one answers 404), then sync again with `resyncFrom()`.
         */
        public bool $gap,
        /** The oldest notice the server still retains; null when it did not say. */
        public ?DateTimeImmutable $oldestAvailable,
        /** True when the run stopped at its `limit` with more notices to go. */
        public bool $more,
    ) {}

    /** After a gap: the start for the next run (inclusive `since` at the oldest retained notice). */
    public function resyncFrom(): ?DateTimeImmutable
    {
        return $this->gap ? $this->oldestAvailable : null;
    }
}
