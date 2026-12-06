<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Enums\TransitionKind;
use Furni\Hydration\Reader;

/** How a revision changed from `fromRevision` (derived). */
final readonly class RevisionTransition
{
    public function __construct(
        public TransitionKind $kind,
        /** Wire `sprites_added`. */
        public int $spritesAdded,
        /** Wire `sprites_removed`. */
        public int $spritesRemoved,
        /** Wire `sprites_redrawn`. */
        public int $spritesRedrawn,
        /** Wire `from_revision`. */
        public int $fromRevision,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->enum('kind', TransitionKind::class), $r->int('sprites_added'), $r->int('sprites_removed'), $r->int('sprites_redrawn'), $r->int('from_revision'));
    }
}
