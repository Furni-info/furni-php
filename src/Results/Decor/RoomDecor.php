<?php

declare(strict_types=1);

namespace Furni\Results\Decor;

use Furni\Data\Decor\DecorCategory;
use Furni\Data\Decor\DecorLandscape;
use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/**
 * The room decor catalogue (`/render/room/decor`): every floor pattern, wallpaper pattern and
 * landscape the room renderer can draw, as ids a RoomSpec `decor` field accepts, each with the
 * grayscale texture it is tinted from (fetch one with `Render::roomTexture($tex)`). Keyless, global
 * (no hotel), cost 0. The catalogue lists exactly what the renderer resolves: an id missing here
 * is not an id it knows. Category labels are generated, not Habbo's.
 */
final readonly class RoomDecor extends Result
{
    /**
     * @param list<DecorCategory> $floor
     * @param list<DecorCategory> $wall
     */
    public function __construct(
        public array $floor,
        public array $wall,
        public DecorLandscape $landscape,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(
            $r->listOf('floor', DecorCategory::fromReader(...)),
            $r->listOf('wall', DecorCategory::fromReader(...)),
            DecorLandscape::fromReader($r->object('landscape')),
            $context,
        );
    }
}
