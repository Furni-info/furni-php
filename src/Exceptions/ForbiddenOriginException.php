<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 403 forbidden-origin: a publishable (`pk_`) key was used from an `Origin` or `Referer` that is not
 * on its allow-list. Publishable keys are for browsers, whose own Origin header the
 * allow-list checks. A server-side app should use a secret (`sk_`) key; the SDK never sets an Origin.
 */
final class ForbiddenOriginException extends ForbiddenException {}
