<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 invalid-spec: e.g. figure encoding found nothing encodable, or a room plan of more than 72 rows or a row of more than 72 tiles. */
final class InvalidSpecException extends UnprocessableException {}
