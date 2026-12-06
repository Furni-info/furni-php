<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 400 invalid-cursor: the cursor is malformed, or belongs to a different query (a cursor is bound
 * to the filters and sort that produced it). Start again from the first page, without a cursor.
 *
 * The SDK never restarts on its own, in `page()`, `stream()` or `take()->list()`: a restarted walk
 * would silently repeat or skip items. Items a stream already yielded stay yielded; a list fails
 * whole. The message carries the restart guidance.
 */
final class InvalidCursorException extends BadRequestException {}
