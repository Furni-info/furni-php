<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Hydration\Reader;

/**
 * The short capability set every furni summary carries. Capabilities are
 * authoritative about the entity; `isClothing` is what decides whether `FurniData::Clothing`
 * applies. The full set of fourteen is on {@see FurniDetail::$capabilities}.
 */
final readonly class SummaryCapabilities
{
    public function __construct(
        public bool $tradeable,
        public bool $rare,
        public bool $ltd,
        public bool $nft,
        /** Wire `is_clothing`: `/clothing/{cn}` exists. */
        public bool $isClothing,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self($r->bool('tradeable'), $r->bool('rare'), $r->bool('ltd'), $r->bool('nft'), $r->bool('is_clothing'));
    }
}
