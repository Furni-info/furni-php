<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 400: the request was malformed or used a parameter incorrectly. */
class BadRequestException extends FurniApiException {}
