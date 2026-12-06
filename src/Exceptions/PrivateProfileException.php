<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 403 private-profile: the Habbo has a private profile; only the basic card is served. */
final class PrivateProfileException extends ForbiddenException {}
