<?php

declare(strict_types=1);

namespace Furni\Operations;

/**
 * What the `hotel` parameter means for one operation, as its contract declares it. A hotel context
 * is applied exactly where this is not `None`, with exactly this meaning. The SDK never reinterprets
 * it.
 *
 * @internal
 */
enum HotelParam
{
    /** Hotel-independent: a hotel context is ignored (e.g. a furni's revision history). */
    case None;
    /** Localizes names and text; does not filter. */
    case Localize;
    /** Localizes and filters to entities the hotel carries (the catalogue lists). */
    case LocalizeAndFilter;
    /** Filters counts to entities the hotel carries (furni lines, categories). */
    case FilterCounts;
    /** Localizes and adds a hotel-specific valuation group. */
    case Valuation;
    /** The operation cannot run without a hotel (resolving a hotel-numeric id). */
    case Required;
    /** Filters a ledger to one hotel (coverage). */
    case LedgerFilter;
    /** Narrows a cross-hotel answer to one hotel; never defaults (an item's price heads). */
    case Filter;
}
