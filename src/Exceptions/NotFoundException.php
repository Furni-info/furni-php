<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 404 not-found: the entity does not exist. Nonexistence is never an availability state. Note: a deployment that does not serve an endpoint family also answers 404. */
final class NotFoundException extends FurniApiException {}
