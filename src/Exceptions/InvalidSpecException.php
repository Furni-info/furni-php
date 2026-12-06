<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 invalid-spec: e.g. figure encoding found nothing encodable. */
final class InvalidSpecException extends UnprocessableException {}
