<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/** One field's change against the previous revision; `before`/`after` are null when the value was absent. */
final readonly class RevisionDiff
{
    public function __construct(
        /** The catalogue field: `name`, `description`, `category`, `line`, `type`, `is_rare`, `is_tradeable`. */
        public string $field,
        public ?string $before,
        public ?string $after,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->string('field'), $r->nullableString('before'), $r->nullableString('after'));
    }
}
