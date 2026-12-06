<?php

declare(strict_types=1);

namespace Furni\Cache;

/**
 * How a context uses the HTTP representation cache. Set with `withCache(Cache::revalidate())`;
 * inherited by every query and by `raw()`.
 */
enum CacheMode: string
{
    /** Serve fresh representations locally; revalidate stale ones with their ETag. */
    case Default = 'default';
    /** Always ask the server: send the stored ETag (a 304 still reuses the body), never serve locally. */
    case Revalidate = 'revalidate';
    /** Skip the cache entirely: no read, no write, no conditional request. */
    case Bypass = 'bypass';
}
