<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 scene-too-large: the room spec's canvas would exceed 4096×4096 (09-render). */
final class SceneTooLargeException extends UnprocessableException {}
