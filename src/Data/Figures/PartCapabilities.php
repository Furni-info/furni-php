<?php

declare(strict_types=1);

namespace Furni\Data\Figures;

use Furni\Hydration\Reader;

/** What the item wearing an outfit part can do (OutfitPart `capabilities`, derived). */
final readonly class PartCapabilities
{
    public function __construct(
        public bool $tradeable,
        public bool $ltd,
        public bool $nft,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->bool('tradeable'), $r->bool('ltd'), $r->bool('nft'));
    }
}
