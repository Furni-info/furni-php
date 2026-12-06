<?php

declare(strict_types=1);

namespace Furni\Data\Bundles;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Meta\Timing;

/**
 * One release of a bundle as Furni.info knows it. There is no published release time: `timing`
 * is a first sighting in the catalogue or an archive capture, and `timing->latest` is the bound to
 * display. `badge` is the release badge, or null.
 */
final readonly class BundleRelease
{
    public function __construct(
        public Timing $timing,
        public ?Ref $badge,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(Timing::fromReader($r->object('timing')), $r->has('badge') ? Ref::fromReader($r->object('badge')) : null);
    }
}
