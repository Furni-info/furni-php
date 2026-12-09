<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 unknown-landscape: a well-formed `decor.landscape` id that names no landscape plane (09-render). */
final class UnknownLandscapeException extends UnprocessableException {}
