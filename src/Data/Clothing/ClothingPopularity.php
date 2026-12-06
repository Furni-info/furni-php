<?php

declare(strict_types=1);

namespace Furni\Data\Clothing;

use Furni\Hydration\Reader;
use Furni\Results\Result;
use Furni\Results\ResultContext;

/** `$nl->clothing()->item($cn)->popularity()->get()`: the item's {@see Popularity}, with `meta()` (the method, the tracked population). */
final readonly class ClothingPopularity extends Result
{
    public function __construct(
        public Popularity $popularity,
        ResultContext $context,
    ) {
        parent::__construct($context);
    }

    /** @internal */
    public static function fromReader(Reader $r, ResultContext $context): self
    {
        return new self(Popularity::fromReader($r), $context);
    }
}
