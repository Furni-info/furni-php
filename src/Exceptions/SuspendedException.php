<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 403 suspended: the key or app is suspended; the detail carries the reason and the appeal path. */
final class SuspendedException extends ForbiddenException {}
