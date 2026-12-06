<?php

declare(strict_types=1);

namespace Furni\Operations;

/**
 * How a query parameter's value is serialized (see {@see ParamSerializer}).
 *
 * @internal
 */
enum ParamType
{
    case String;
    case Int;
    case Bool;
    /** An int or float, written in plain decimal (no exponent); the server enforces its range. */
    case Number;
    /** One of a documented set of values; validated locally. */
    case Enum;
    /** A sort key from the documented set; validated locally. */
    case Sort;
    case Hotel;
    /** RFC 3339 UTC timestamp ending in `Z`. */
    case Timestamp;
    /** A calendar date, `YYYY-MM-DD`. */
    case Date;
    /** Page size. */
    case Limit;
    /** An opaque cursor: never inspected, never altered. */
    case Cursor;
    /** A comma list of embed names; de-duplicated and sorted like the server does. */
    case Include;
}
