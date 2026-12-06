<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use Throwable;

/**
 * Marker for every exception the SDK throws. Catch this to handle anything Furni-related.
 */
interface FurniException extends Throwable {}
