<?php

declare(strict_types=1);

namespace Furni\Data\Meta;

use Furni\Hydration\Reader;

/** The app a key belongs to (`/meta/quota`). */
final readonly class QuotaApp
{
    public function __construct(public int $id, public string $name) {}

    public static function fromReader(Reader $r): self
    {
        return new self($r->int('id'), $r->string('name'));
    }
}
