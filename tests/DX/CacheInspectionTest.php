<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Cache\Cache;
use Furni\Cache\CacheStatus;

final class CacheInspectionTest extends FansiteTestCase
{
    public function test_cache_age_and_data_freshness_are_different_questions(): void
    {

        $furni = $this->fansite();
        $furni->furni()->get('throne');
        $item = $furni->furni()->get('throne');

        self::assertSame(CacheStatus::Hit, $item->response()->cache()->status);
        self::assertSame(1, $this->transport->sentCount());
        self::assertNotEquals($item->response()->cache()->storedAt, $item->meta()->freshness->asOf);
    }

    public function test_explicit_revalidation_sends_if_none_match(): void
    {

        $furni = $this->fansite();
        $first = $furni->furni()->get('throne');
        $again = $furni->withCache(Cache::revalidate())->furni()->get('throne');

        $this->assertLastHeader('If-None-Match', $first->response()->etag());
        self::assertSame(CacheStatus::Revalidated, $again->response()->cache()->status);
    }
}
