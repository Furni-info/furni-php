<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 422 invalid-custom-id: a composed room's custom_id is 1–64 of A-Z a-z 0-9 _ . : -. */
final class InvalidCustomIdException extends UnprocessableException {}
