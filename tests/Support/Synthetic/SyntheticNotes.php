<?php

declare(strict_types=1);

namespace Furni\Tests\Support\Synthetic;

use Furni\Hydration\Reader;

final readonly class SyntheticNotes
{
    public function __construct(public int $n, public string $text, public ?string $hotel) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('n'), $r->string('text'), $r->nullableString('hotel'));
    }
}
