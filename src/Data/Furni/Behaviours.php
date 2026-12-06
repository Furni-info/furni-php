<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** What an avatar or another item can do with this one, as its declarations say. */
final readonly class Behaviours
{
    public function __construct(
        public bool $sit,
        public bool $lay,
        public bool $stand,
        public bool $stack,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->bool('sit'), $r->bool('lay'), $r->bool('stand'), $r->bool('stack'));
    }
}
