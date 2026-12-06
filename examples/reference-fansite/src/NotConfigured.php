<?php

declare(strict_types=1);

namespace FurniClub;

use RuntimeException;

/** Live mode is selected, but the server-side configuration is incomplete. Messages never contain values. */
final class NotConfigured extends RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('The site is not configured for live mode: '.implode(' ', $problems));
    }
}
