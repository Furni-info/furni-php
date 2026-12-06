<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 400 unknown-parameter: the endpoint does not define this parameter (Furni.info never silently
 * ignores one). {@see param()} names it.
 */
final class UnknownParameterException extends BadRequestException
{
    public function param(): ?string
    {
        return $this->problem()?->param;
    }
}
