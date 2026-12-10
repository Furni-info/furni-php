<?php

declare(strict_types=1);

namespace FurniClubV2\Guard;

/** Thrown by the guarded transport when nothing answers the refusal itself (tests, scripts). */
final class GuardRefused extends \RuntimeException
{
    public function __construct(public readonly Refusal $refusal)
    {
        parent::__construct('The demo guard refused this call ('.$refusal->kind.'); nothing was sent.');
    }
}
