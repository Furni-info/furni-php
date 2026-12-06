<?php

declare(strict_types=1);

namespace Furni\Enums;

/** A market history's window back from now (`period`); the server's default is `Days30`. */
enum HistoryPeriod: string
{
    case Days7 = '7d';
    case Days14 = '14d';
    case Days30 = '30d';
    case Days90 = '90d';
    case Year = '1y';
    /** Back to the start of the held archive. */
    case All = 'all';
}
