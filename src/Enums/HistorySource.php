<?php

declare(strict_types=1);

namespace Furni\Enums;

/**
 * Who collected a daily history point: `FurniInfo` (our own collection of that day, a
 * `fact`) or `HabboapiSite` (the third-party archive, `archived`; its row carries a `credit`).
 */
enum HistorySource: string
{
    use WireEnum;

    case FurniInfo = 'furni.info';
    case HabboapiSite = 'habboapi.site';

    case Unrecognized = '';
}
