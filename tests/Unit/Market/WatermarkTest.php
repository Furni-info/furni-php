<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Market;

use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Market\Watermark;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class WatermarkTest extends TestCase
{
    public function test_a_rendered_page_gives_its_stamp_minus_the_overlap(): void
    {
        $page = Furni::client('test-key', transport: MarketFixtures::transport())->hotel(Hotel::NL)->market()->prices()->page();

        self::assertSame('2026-09-28T10:10:02Z', Watermark::fromPage($page)->toString(), 'as_of 10:11:02 minus 60 s');
        self::assertSame('2026-09-28T10:06:02Z', Watermark::fromPage($page, Watermark::CATALOGUE_OVERLAP_SECONDS)->toString(), 'the catalogue overlap');
    }

    public function test_a_page_watermark_starts_a_delta_of_its_rows(): void
    {
        $delta = MarketFixtures::deltaTransport();
        $prices = Furni::client('test-key', transport: $delta)->hotel(Hotel::NL)->market()->prices();

        $page = $prices->page(limit: 1000);
        $next = $prices->watch(Watermark::fromPage($page))->poll();

        self::assertSame(MarketFixtures::DELTA_W0, Watermark::fromPage($page)->toString(), 'the same start a first full poll leaves here');
        self::assertSame(MarketFixtures::DELTA_W0, MockTransport::queryOf($delta->sent()[1])['changed_since'] ?? null);
        self::assertCount(3, $next);
    }

    public function test_stored_watermarks_are_utc_seconds(): void
    {
        self::assertSame('2026-09-28T08:10:02Z', (new Watermark(new \DateTimeImmutable('2026-09-28T10:10:02+02:00')))->toString());
        self::assertSame('2026-09-28T10:10:02Z', Watermark::fromString('2026-09-28T10:10:02Z')->max(Watermark::fromString('2026-09-28T09:00:00Z'))->toString());

        $this->expectException(InvalidArgumentException::class);
        Watermark::fromString('2026-09-28 10:10:02');
    }
}
