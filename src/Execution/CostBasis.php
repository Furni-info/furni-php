<?php

declare(strict_types=1);

namespace Furni\Execution;

/** Where a cost estimate comes from. Costs are server policy; the SDK learns them. */
enum CostBasis: string
{
    /** Every operation's cost was observed from `X-RateLimit-Cost`. */
    case Learned = 'learned';
    /** No operation's cost has been observed yet; the contract default (1) is assumed. */
    case Default = 'default';
    case Mixed = 'mixed';
}
