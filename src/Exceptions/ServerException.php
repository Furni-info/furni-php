<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 5xx: the server could not answer. Furni.info data endpoints answer 503 temporarily-unavailable rather than 500. */
class ServerException extends FurniApiException {}
