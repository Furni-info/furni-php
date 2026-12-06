<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Enums\HandMode;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `$client->handItems()`: the hand-item reference, fixtures from schema 08. */
final class HandItemsQueryTest extends TestCase
{
    private MockTransport $transport;

    private function client(): \Furni\Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('test-key', transport: $this->transport);
    }

    public function test_the_reference_is_one_bounded_request_and_names_may_be_null(): void
    {
        $items = $this->client()->handItems()->list();

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame('hand_items.list', $this->transport->lastRequest()?->operation);
        self::assertCount(4, $items);
        [$tea, $juice, $unnamed, $noArt] = $items->toArray();
        self::assertSame([1, true, true, true, ['crr', 'drk'], 'Tea', Hotel::COM], [$tea->id, $tea->hasArt, $tea->carryArt, $tea->drinkArt, $tea->modes, $tea->name, $tea->nameHotel]);
        self::assertSame([false, true], [$juice->hasMode(HandMode::Carry), $juice->hasMode(HandMode::Drink)]);
        self::assertSame([76, null, null], [$unnamed->id, $unnamed->name, $unnamed->nameHotel], 'an id with art and no name is a row with name null');
        self::assertSame([false, [], 'Mystery'], [$noArt->hasArt, $noArt->modes, $noArt->name], 'a named id without art is a row with has_art false');
    }

    public function test_the_filters_are_sent_and_an_undocumented_mode_fails_before_a_request(): void
    {
        $drinks = $this->client()->handItems()->filter(hasArt: true, mode: HandMode::Drink)->list();

        self::assertStringEndsWith('/hand-items?has_art=true&mode=drk', (string) $this->transport->lastRequest()?->url);
        self::assertCount(2, $drinks);
        self::assertSame(2, $this->client()->handItems()->filter(mode: 'drk', hasArt: true)->list()->count());

        $this->expectException(\InvalidArgumentException::class);
        $this->client()->handItems()->filter(mode: 'sip');
    }

    public function test_a_hotel_context_localizes_the_names(): void
    {
        $client = $this->client();
        $client->hotel(Hotel::NL)->handItems()->list();

        self::assertStringContainsString('hotel=nl', (string) $this->transport->lastRequest()?->url);
    }

    public function test_a_mode_the_game_adds_later_is_kept_as_served(): void
    {
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => MockResponse::envelope(
            [['id' => 5, 'has_art' => true, 'carry_art' => false, 'drink_art' => false, 'modes' => ['hld'], 'name' => null, 'name_hotel' => null]],
            MockResponse::meta(['page' => ['count' => 1, 'limit' => 1, 'next_cursor' => null, 'total' => 1]]),
        )));
        $item = $client->handItems()->first();

        self::assertNotNull($item);
        self::assertSame(['hld'], $item->modes);
        self::assertFalse($item->hasMode(HandMode::Carry));
    }
}
