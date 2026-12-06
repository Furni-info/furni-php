<?php

declare(strict_types=1);

namespace Furni\Data\Decor;

use Furni\Hydration\Reader;

/** The landscapes the room renderer draws: skies, scenes and the animated `sprites` (texture names). A landscape id is `{sky}.{scene}`. */
final readonly class DecorLandscape
{
    /**
     * @param list<LandscapeSky>   $skies
     * @param list<LandscapeScene> $scenes
     * @param list<string>         $sprites texture names
     */
    public function __construct(
        public array $skies,
        public array $scenes,
        public array $sprites,
    ) {}

    /** @internal */
    public static function fromReader(Reader $r): self
    {
        return new self(
            $r->listOf('skies', LandscapeSky::fromReader(...)),
            $r->listOf('scenes', LandscapeScene::fromReader(...)),
            $r->stringList('sprites'),
        );
    }
}
