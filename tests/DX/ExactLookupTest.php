<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Exceptions\NotFoundException;
use Furni\FurniData;
use Furni\Hotel;

final class ExactLookupTest extends FansiteTestCase
{
    public function test_get_is_one_request_and_details_are_satisfied_by_the_root(): void
    {

        $nl = $this->fansite()->hotel(Hotel::NL)->furni();

        $throne = $nl->with(FurniData::Details)->get('throne');

        self::assertSame('throne', $throne->classname);
        self::assertSame(1, $this->transport->sentCount());                         // Details == the root
        // Reconciled with the report vocabulary: a relation the root satisfies is
        // resolved without a request and counted as `skipped` (it was `deduplicated` in this
        // earlier sketch); `deduplicated` counts identical planned requests. Same behaviour.
        self::assertSame(1, $throne->execution()->skipped);
        self::assertSame(0, $throne->execution()->deduplicated);
    }

    public function test_find_returns_null_and_get_throws_on_404(): void
    {

        $furni = $this->fansite()->furni();

        self::assertNull($furni->find('definitely_not_a_classname'));
        $this->expectException(NotFoundException::class);
        $furni->get('definitely_not_a_classname');
    }

    public function test_stack_marker_is_encoded_and_many_lookups_dedupe(): void
    {

        $items = $this->fansite()->furni()->findMany(['rare_dragonlamp*3', 'throne', 'throne']);

        $this->assertSentPath('/v1/furni/rare_dragonlamp%2A3');
        self::assertSame(2, $this->transport->sentCount());
        self::assertTrue($items->has('throne'));
    }
}
