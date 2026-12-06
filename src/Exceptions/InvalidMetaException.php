<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 invalid-meta: a composed room's meta is not a JSON object. */
final class InvalidMetaException extends UnprocessableException {}
