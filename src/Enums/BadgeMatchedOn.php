<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * What a badge search hit matched: the badge's code, or one hotel's name for it.
 *
 * @since 1.0.0-beta.2
 */
enum BadgeMatchedOn: string
{
    use WireEnum;

    case Code = 'code';
    case Name = 'name';
    case Unrecognized = '';
}
