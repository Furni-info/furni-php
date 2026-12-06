<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 429 quota-exceeded: a *resource* quota (such as stored rooms) is full. Unlike
 * {@see RateLimitExceededException} this is not time-based, so waiting does not help and the SDK
 * never retries it.
 */
final class QuotaExceededException extends FurniApiException {}
