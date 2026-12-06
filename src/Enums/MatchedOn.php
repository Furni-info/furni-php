<?php

declare(strict_types=1);

namespace Furni\Enums;

/** Which of a user's names a search hit matched: the current one, or one held as a former name. */
enum MatchedOn: string
{
    use WireEnum;

    case Name = 'name';
    case FormerName = 'former_name';
    case Unrecognized = '';
}
