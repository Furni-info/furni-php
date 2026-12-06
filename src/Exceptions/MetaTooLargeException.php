<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 meta-too-large: a composed room's meta is over 2 KB. */
final class MetaTooLargeException extends UnprocessableException {}
