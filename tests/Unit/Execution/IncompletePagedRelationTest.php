<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Cache\Cache;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\RelationState;
use Furni\Tests\Support\Synthetic\SyntheticData;
use Furni\Tests\Support\Synthetic\SyntheticEnrichedQuery;
use Furni\Tests\Support\Synthetic\SyntheticWorld;
use PHPUnit\Framework\TestCase;

/**
 * Regression: an incomplete paged relation is never Loaded, and missing pagination metadata never means finished.
 */
final class IncompletePagedRelationTest extends TestCase
{
    // ================= 3. incomplete paged relations =================

    public function test_a_missing_continuation_page_is_never_a_loaded_prefix(): void
    {
        foreach ([false, true] as $partial) {
            $world = SyntheticWorld::entries(1);
            $world->parts = [0 => 5];
            $world->partsContinuationNull = true;
            $transport = $world->transport();
            $client = Furni::client('k', transport: $transport, cache: Cache::none());

            $query = SyntheticEnrichedQuery::on($client)->with(SyntheticData::Parts);
            $entry = ($partial ? $query->allowPartial() : $query)->first();
            self::assertNotNull($entry);

            $relation = $entry->relation(SyntheticData::Parts);
            self::assertSame(RelationState::Unavailable, $relation->state, $partial ? 'partial mode' : 'default mode');
            self::assertFalse($entry->loaded(SyntheticData::Parts));
            self::assertSame('synthetic-page-missing', $relation->availability()?->reason, 'the failing page\'s availability');
            self::assertSame('01SYNMISSING0', $relation->response()?->requestId(), 'the failing page\'s response');
            self::assertStringContainsString('incomplete', (string) $relation->reason());
        }
    }

    public function test_missing_page_metadata_never_means_finished(): void
    {
        $world = SyntheticWorld::entries(1);
        $world->parts = [0 => 5];
        $world->partsNoPageMeta = true;
        $client = Furni::client('k', transport: $world->transport(), cache: Cache::none());

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('meta.page');
        SyntheticEnrichedQuery::on($client)->with(SyntheticData::Parts)->first();
    }
}
