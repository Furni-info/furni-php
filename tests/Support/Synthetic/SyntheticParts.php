<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

final readonly class SyntheticParts
{
    /** @param list<string> $parts every part, from every page */
    public function __construct(public array $parts, public int $pages) {}
}
