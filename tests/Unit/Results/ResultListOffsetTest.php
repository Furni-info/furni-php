<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Results;

use Furni\Furni;
use Furni\Testing\SearchFixtures;
use PHPUnit\Framework\TestCase;

/** A result list is not an array: the mistake of indexing one is answered with what to write instead. */
final class ResultListOffsetTest extends TestCase
{
    public function test_indexing_a_list_says_to_use_first_or_iteration(): void
    {
        $list = Furni::client('test-key', transport: SearchFixtures::transport())->badges()->search('login')->list();

        self::assertNotNull($list->first());
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Use first()');

        self::assertNull($list[0]);
    }

    public function test_isset_is_false_and_never_throws_so_template_engines_can_probe_it(): void
    {
        $list = Furni::client('test-key', transport: SearchFixtures::transport())->badges()->search('login')->list();

        self::assertFalse(isset($list[0]));
        self::assertTrue(empty($list[0]), 'empty() asks offsetExists first and must not throw');
    }

    public function test_last_is_the_final_item_or_null(): void
    {
        $list = Furni::client('test-key', transport: SearchFixtures::transport())->badges()->search('login')->list();
        $items = $list->toArray();

        self::assertSame(end($items), $list->last());
        self::assertNull(Furni::client('test-key', transport: SearchFixtures::transport())->badges()->search(SearchFixtures::NO_MATCH)->list()->last());
    }

    public function test_writing_and_unsetting_refuse_with_the_same_advice(): void
    {
        $list = Furni::client('test-key', transport: SearchFixtures::transport())->badges()->search('login')->list();

        try {
            $list[] = 1;
            self::fail('an array write on a list must throw');
        } catch (\LogicException $e) {
            self::assertStringContainsString('toArray()', $e->getMessage());
        }
        try {
            unset($list[0]);
            self::fail('unset on a list must throw');
        } catch (\LogicException $e) {
            self::assertStringContainsString('first()', $e->getMessage());
        }
        self::assertCount(count($list->toArray()), $list);
    }
}
