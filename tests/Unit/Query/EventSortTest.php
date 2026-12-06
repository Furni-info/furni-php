<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Enums\EventSort;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\EventFixtures;
use Furni\Testing\MarketFixtures;
use PHPUnit\Framework\TestCase;

/** `sort` on the activity feed and the market log: `-detected_at` (default) and `detected_at`. */
final class EventSortTest extends TestCase
{
    public function test_the_activity_feed_sends_the_sort(): void
    {
        $transport = EventFixtures::transport();
        $nl = Furni::client('test-key', transport: $transport)->hotel(Hotel::NL);

        $nl->activity()->sortBy(EventSort::OldestFirst)->page();
        self::assertSame('activity.feed', $transport->lastRequest()?->operation);
        self::assertStringContainsString('sort=detected_at', $transport->lastRequest()->url);

        $nl->activity()->sortBy('-detected_at')->page();
        self::assertStringContainsString('sort=-detected_at', $transport->lastRequest()->url);

        $nl->activity()->page();
        self::assertStringNotContainsString('sort=', $transport->lastRequest()->url, 'the default is not sent');
    }

    public function test_the_market_log_sends_the_sort_and_refuses_an_undocumented_one(): void
    {
        $transport = MarketFixtures::transport();
        $market = Furni::client('test-key', transport: $transport)->hotel(Hotel::NL)->market();

        $market->events()->sortBy(EventSort::OldestFirst)->page();
        self::assertSame('market.events', $transport->lastRequest()?->operation);
        self::assertStringContainsString('sort=detected_at', $transport->lastRequest()->url);

        $this->expectException(\InvalidArgumentException::class);
        $market->events()->sortBy('name');
    }
}
