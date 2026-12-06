<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\FurniData;
use Furni\Hotel;

final class BestSearchMatchTest extends FansiteTestCase
{
    public function test_first_asks_the_server_for_exactly_one_result(): void
    {

        $match = $this->fansite()
            ->hotel(Hotel::COM)
            ->furni()
            ->search('angel')
            ->with(FurniData::Details)
            ->first();

        self::assertNotNull($match);
        self::assertIsString($match->detail->description ?? '');

        self::assertSame(2, $this->transport->sentCount());
        $this->assertSent('furni.search', ['q' => 'angel', 'hotel' => 'com', 'limit' => '1']);
        $this->assertSent('furni.show', ['classname' => $match->classname, 'hotel' => 'com']);
    }

    public function test_no_match_is_null_not_an_exception(): void
    {

        self::assertNull($this->fansite()->furni()->search('zzzzqqq')->first());
    }
}
