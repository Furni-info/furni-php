<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Meta;

use Furni\Meta\Meta;
use Furni\Testing\MockResponse;
use PHPUnit\Framework\TestCase;

/** `meta.credits`: the credit texts a figure derived from daily history carries. */
final class MetaCreditsTest extends TestCase
{
    public function test_credits_are_read_and_default_to_empty(): void
    {
        self::assertSame(['Collected by QDave, habboapi.site'], Meta::fromArray(MockResponse::meta(['credits' => ['Collected by QDave, habboapi.site']]))->credits);
        self::assertSame([], Meta::fromArray(MockResponse::meta(['credits' => []]))->credits);
        self::assertSame([], Meta::fromArray(MockResponse::meta())->credits, 'absent on a response not derived from history');
    }
}
