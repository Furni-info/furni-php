<?php

declare(strict_types=1);

namespace Furni\Erasures;

use Furni\Exceptions\FurniException;
use RuntimeException;
use Throwable;

/**
 * Your erase callback threw during `sync()`. Nothing after that notice was handled; `cursor` is the
 * position after the last notice that succeeded: persist it, and the next run starts again at the
 * notice that failed. Your exception is `getPrevious()`.
 */
final class ErasureSyncInterrupted extends RuntimeException implements FurniException
{
    public function __construct(
        public readonly ErasureCursor $cursor,
        public readonly int $processed,
        Throwable $previous,
    ) {
        parent::__construct(sprintf('The erase callback failed after %d notice(s); persist the cursor and run again.', $processed), 0, $previous);
    }
}
