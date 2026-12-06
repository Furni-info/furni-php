<?php

declare(strict_types=1);

namespace Furni\Erasures;

use DateTimeImmutable;
use Furni\Exceptions\FurniException;
use RuntimeException;

/**
 * The erasure cursor is older than the server's retention (`410 retention-exceeded`): notices may
 * have been missed. `sync()` reports it as `gap`; `page()` throws it. Recover by re-checking the
 * Habbos you store, then reading from `oldestAvailable`.
 */
final class ErasureRetentionExceeded extends RuntimeException implements FurniException
{
    public function __construct(public readonly ?DateTimeImmutable $oldestAvailable)
    {
        parent::__construct('The erasure cursor is older than the retained notices: some may have been missed. Re-check the Habbos you store, then read from the oldest retained notice.');
    }
}
