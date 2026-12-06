<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 503 temporarily-unavailable: the data cannot be served right now. {@see retryAfter()} says when
 * the server suggests trying again.
 */
final class TemporarilyUnavailableException extends ServerException implements RetryableException
{
    use HasRetryAfter;
}
