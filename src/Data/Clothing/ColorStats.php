<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/** `$nl->clothing()->item($cn)->colors()->get()`: which colourways are worn, most worn first. */
final readonly class ColorStats extends Result
{
    /**
     * @param list<ColorStat> $colorways
     */
    public function __construct(
        public Ref $furni,
        public int $wearerCount,
        public array $colorways,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(Ref::fromReader($r->object('furni')), $r->int('wearer_count'), $r->listOf('colorways', ColorStat::fromReader(...)), $context);
    }
}
