<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * A Habbo group's type, as Habbo publishes it, lower-cased (OBJECTS GroupSummary): who may join.
 * A type Habbo adds is relayed as `Unrecognized` until this vocabulary learns it (it joins the
 * contract by errata). Also the `type` filter of group search.
 */
enum GroupType: string
{
    use WireEnum;

    case Normal = 'normal';
    case Exclusive = 'exclusive';
    case Closed = 'closed';
    case Unrecognized = '';
}
