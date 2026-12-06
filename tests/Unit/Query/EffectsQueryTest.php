<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Enums\EffectKind;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `$client->effects()`: the effect and dance catalogue, fixtures from schema 08. */
final class EffectsQueryTest extends TestCase
{
    private MockTransport $transport;

    private function client(): \Furni\Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('test-key', transport: $this->transport);
    }

    public function test_the_catalogue_is_one_bounded_request_and_names_may_be_null(): void
    {
        $effects = $this->client()->effects()->list();

        self::assertSame(1, $this->transport->sentCount());
        self::assertSame('effects.list', $this->transport->lastRequest()?->operation);
        self::assertCount(4, $effects);
        [$spot, $board, $noArt, $dance] = $effects->toArray();
        self::assertSame(['1', 'Spotlight', 'fx', EffectKind::Effect, true, 'Spotlight', Hotel::NL], [$spot->id, $spot->lib, $spot->type, $spot->kind, $spot->hasArt, $spot->name, $spot->nameHotel]);
        self::assertSame('Hoverboard', $board->name, 'a bare name equal to its library name is a real name');
        self::assertSame([false, null, null], [$noArt->hasArt, $noArt->name, $noArt->nameHotel]);
        self::assertSame(['dance.1', EffectKind::Dance, null], [$dance->id, $dance->kind, $dance->description]);
    }

    public function test_the_filters_are_sent_and_an_undocumented_type_fails_before_a_request(): void
    {
        $dances = $this->client()->effects()->filter(type: EffectKind::Dance, hasArt: true)->list();

        self::assertStringEndsWith('/effects?has_art=true&type=dance', (string) $this->transport->lastRequest()?->url);
        self::assertCount(1, $dances);

        $this->expectException(\InvalidArgumentException::class);
        $this->client()->effects()->filter(type: 'emote');
    }

    public function test_a_hotel_context_localizes_the_names(): void
    {
        $client = $this->client();
        $client->hotel(Hotel::NL)->effects()->list();

        self::assertStringContainsString('hotel=nl', (string) $this->transport->lastRequest()?->url);
    }

    public function test_a_kind_the_map_adds_later_is_kept_as_served(): void
    {
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => \Furni\Testing\MockResponse::envelope(
            [['id' => 'emote.1', 'lib' => 'Emote1', 'type' => 'emote', 'has_art' => true, 'name' => null, 'name_hotel' => null, 'description' => null]],
            \Furni\Testing\MockResponse::meta(['page' => ['count' => 1, 'limit' => 1, 'next_cursor' => null, 'total' => 1]]),
        )));
        $effect = $client->effects()->first();

        self::assertSame(['emote', EffectKind::Unrecognized], [$effect?->type, $effect?->kind]);
    }
}
