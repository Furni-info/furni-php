<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Market;

use Furni\Enums\MarketEventType;
use Furni\Enums\MoveDirection;
use Furni\Enums\MoverWindow;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelContext;
use Furni\Results\Market\Watermark;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The S8a market log and movers, answered by the schema 04 and 05 examples: market.events,
 * furni.market.events, insights.movers.
 */
final class MarketLogQueriesTest extends TestCase
{
    private MockTransport $transport;

    private function nl(): HotelContext
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('k', transport: $this->transport)->hotel(Hotel::NL);
    }

    private function last(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_the_hotel_log_its_sides_and_filters(): void
    {
        $nl = $this->nl();
        $page = $nl->market()->events()->types(MarketEventType::PriceDropped, MarketEventType::OfferVanished)->filter(classname: 'throne')->between('2026-09-17T00:00:00Z', new \DateTimeImmutable('2026-09-17T12:00:00.4+02:00'))->page(20);
        self::assertSame('market.events', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/hotels/nl/market/events?classname=throne&limit=20&since=2026-09-17T00:00:00Z&types=market.price_dropped,market.offer_vanished&until=2026-09-17T10:00:00Z', $this->last());

        [$vanished, $dropped] = $page->toArray();
        self::assertSame([MarketEventType::OfferVanished, true, '918175534', 380, null, null], [$vanished->type, $vanished->isRemoval(), $vanished->listing?->offerId, $vanished->listing?->price, $vanished->before, $vanished->after], 'the listing side is the listing');
        self::assertSame([MarketEventType::PriceDropped, false, 400, 380, null], [$dropped->type, $dropped->isRemoval(), $dropped->before?->currentPrice, $dropped->after?->currentPrice, $dropped->listing]);
        self::assertSame(['throne', '2026-09-17T10:01:03+00:00'], [$vanished->subject->id, $vanished->timing->earliest?->format(DATE_ATOM)]);
    }

    public function test_a_log_refuses_another_streams_types(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('market.events never serves');
        $this->nl()->market()->events()->types(MarketEventType::Unrecognized);
    }

    public function test_the_item_log_and_the_catch_up(): void
    {
        $nl = $this->nl();
        $nl->furni()->item('throne')->market()->events()->since('2026-09-10T00:00:00Z')->page();
        self::assertSame('furni.market.events', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/furni/throne/market/events?hotel=nl&since=2026-09-10T00:00:00Z', $this->last());

        $delta = $nl->market()->events()->watch(Watermark::fromString('2026-09-17T09:00:00Z'))->poll();
        self::assertSame(['01J8EYQAAAAAAAAAAAAAAAAAAA', '01J8EZ3AAAAAAAAAAAAAAAAAAA'], array_map(static fn($e): string => $e->id, $delta->events), 'oldest first');
        self::assertSame('2026-09-17T10:06:12Z', $delta->watermark?->toString(), 'newest detected_at minus 120 s');
        self::assertStringContainsString('since=2026-09-17T09:00:00Z', $this->last());
    }

    public function test_movers(): void
    {
        $page = $this->nl()->market()->movers()->filter(window: MoverWindow::Days7, direction: MoveDirection::Up, minSold: 3, minPrice: 10)->page();
        self::assertSame('insights.movers', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/hotels/nl/insights/movers?direction=up&min_price=10&min_sold=3&window=7d', $this->last());
        $mover = $page->first();
        self::assertSame([MoverWindow::Hours24, 120, 185, 0.542, MoveDirection::Up, null], [$mover?->window, $mover?->priceFrom, $mover?->priceTo, $mover?->change, $mover?->direction, $mover?->soldCountWindow], 'no 24-hour sales fact');
        self::assertSame('priced_items', $page->meta()->population?->scope);
    }
}
