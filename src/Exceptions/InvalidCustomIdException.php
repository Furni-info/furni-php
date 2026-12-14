<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 invalid-custom-id: a composed room's custom_id must be 1–64 characters from A-Z, a-z, 0-9, underscore, dot, colon and hyphen */
final class InvalidCustomIdException extends UnprocessableException {}
