<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * What an empty list means (`ResultList::emptiness()`;).
 *
 * - `KnownEmpty`: the server looked and there is nothing (`known_empty`), e.g. no badges, or a
 *   filter that matched nothing in a complete list (`no-match`). Safe to render as "none".
 * - `Indeterminate`: the server cannot tell empty from hidden or unknown: `indeterminate`
 *   (`hidden-or-empty`), a partial list (`complete: false`) or a stale one. Never render it as
 *   "none".
 */
enum Emptiness: string
{
    case KnownEmpty = 'known_empty';
    case Indeterminate = 'indeterminate';
}
