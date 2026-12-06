<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 406 not-acceptable: the request's Accept header excluded application/json. */
final class NotAcceptableException extends FurniApiException {}
