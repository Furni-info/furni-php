<?php

declare(strict_types=1);

namespace Furni\Cache;

/** What the cache did for one logical request. */
enum CacheStatus: string
{
    /** Served from a fresh stored representation: no request was made, nothing was charged. */
    case Hit = 'hit';
    /** The stored ETag was sent and the server answered 304: the stored body was reused. */
    case Revalidated = 'revalidated';
    /** A stored representation existed, but the server sent a new one (200), which replaced it. */
    case Refreshed = 'refreshed';
    /** Nothing was stored; the response was fetched (and stored if cacheable). */
    case Miss = 'miss';
    /** The cache was deliberately skipped (`Cache::bypass()`). */
    case Bypass = 'bypass';
    /** The operation or response may not be cached (no-store, private, an error, `/meta/quota`, …). */
    case NotCacheable = 'not-cacheable';
}
