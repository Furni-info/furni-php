<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/** 400 invalid-parameter: a parameter has an invalid value; {@see param()} names it. */
final class InvalidParameterException extends BadRequestException
{
    public function param(): ?string
    {
        return $this->problem()?->param;
    }
}
