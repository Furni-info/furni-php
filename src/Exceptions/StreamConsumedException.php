<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use LogicException;

/**
 * A {@see \Furni\Query\Stream} was iterated a second time. A stream is a single pass over live
 * pages: once iteration has started (even if it was stopped early) it cannot be rewound, because
 * replaying would silently repeat requests. Ask the query for a new stream to start again:
 * `$query->stream()`; queries are immutable and reusable.
 */
final class StreamConsumedException extends LogicException implements FurniException {}
