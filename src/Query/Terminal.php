<?php

declare(strict_types=1);

namespace Furni\Query;

/**
 * The closed terminal vocabulary. Only terminals perform I/O.
 *
 * @internal
 */
enum Terminal: string
{
    case Get = 'get';
    case Find = 'find';
    case GetMany = 'getMany';
    case FindMany = 'findMany';
    case First = 'first';
    case List = 'list';
    case Page = 'page';
    case Stream = 'stream';
    case Action = 'action';
}
