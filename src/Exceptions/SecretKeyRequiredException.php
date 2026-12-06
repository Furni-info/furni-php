<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 403 secret-key-required: a publishable key called a write that needs a secret key (composed rooms `POST`/`DELETE`;). Not an origin problem: use a secret key. */
final class SecretKeyRequiredException extends ForbiddenException {}
