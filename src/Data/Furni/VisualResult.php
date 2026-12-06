<?php

declare(strict_types=1);

namespace Furni\Data\Furni;

use Furni\Results\Result;
use Furni\Results\ResultContext;

/** An item's render metadata, or none (`not_collected`, `assets-not-extracted`: read `meta()->availability`). */
final readonly class VisualResult extends Result
{
    public function __construct(public ?VisualMeta $visual, ResultContext $context)
    {
        parent::__construct($context);
    }
}
