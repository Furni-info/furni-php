<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 423 capture-pending: a stored room whose capture has not completed yet; retry shortly. */
final class CapturePendingException extends FurniApiException implements RetryableException
{
    use HasRetryAfter;
}
