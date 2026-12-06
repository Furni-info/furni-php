<?php

declare(strict_types=1);

namespace Furni\Execution\Scheduling;

use RuntimeException;

/**
 * Thrown at a task's dispatch point when its operation's deadline expired while the request was
 * waiting to be sent (behind `maxInFlight`, or held by pacing): the request is **not** sent. The
 * retry stage turns it into `DeadlineExceededException` with the attempts made so far. Never
 * escapes the pipeline.
 *
 * @internal
 */
final class DispatchExpired extends RuntimeException {}
