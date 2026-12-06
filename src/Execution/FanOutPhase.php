<?php

declare(strict_types=1);

namespace Furni\Execution;

/** When a fan-out limit was crossed. */
enum FanOutPhase: string
{
    /** Before any request: the query's own cardinality × relations exceeds the limit. */
    case Initial = 'initial';
    /** During execution: continuation work discovered from responses would cross the limit. */
    case Continuation = 'continuation';
}
