<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 401 unauthorized: the API key is missing, malformed, revoked or expired. */
final class UnauthorizedException extends FurniApiException {}
