<?php

declare(strict_types=1);

namespace Furni\Execution\Scheduling;

use RuntimeException;

/**
 * Thrown into a task that is abandoned after a sibling failed (fail-fast), so its `finally`
 * blocks run (e.g. in-flight coalescing entries are released). Never escapes the scheduler.
 *
 * @internal
 */
final class Cancelled extends RuntimeException {}
