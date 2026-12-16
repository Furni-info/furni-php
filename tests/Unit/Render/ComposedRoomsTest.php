<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Render;

use Furni\Client;
use Furni\Exceptions\InvalidCustomIdException;
use Furni\Exceptions\InvalidMetaException;
use Furni\Exceptions\MetaTooLargeException;
use Furni\Exceptions\NotFoundException;
use Furni\Exceptions\PayloadTooLargeException;
use Furni\Exceptions\QuotaExceededException;
use Furni\Exceptions\SceneTooLargeException;
use Furni\Exceptions\SecretKeyRequiredException;
use Furni\Exceptions\TooManyItemsException;
use Furni\Exceptions\TooManyWallItemsException;
use Furni\Exceptions\UnknownLandscapeException;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Render\Room\FloorItem;
use Furni\Render\Room\RoomSpec;
use Furni\Render\Room\WallItem;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `$client->composedRooms()`: create / get / list / delete and the client-side limits. */
final class ComposedRoomsTest extends TestCase
{
    private const ID = 'G0AMRTF58WXFF8PWR09MFBETFZ';

    /** @return array<string, mixed> */
    private static function room(bool $withSpec = false, string $id = self::ID, ?string $customId = 'user:8172:draft-2'): array
    {
        $render = ['png' => "https://api.furni.info/v1/render/room/{$id}.png", 'webp' => "https://api.furni.info/v1/render/room/{$id}.webp", 'apng' => "https://api.furni.info/v1/render/room/{$id}.apng"];

        return ['id' => $id, 'custom_id' => $customId, 'meta' => ['title' => 'Beach hangout'], 'created_at' => '2026-08-07T15:12:40Z', 'render' => $render]
            + ($withSpec ? ['spec' => RoomSpec::plan(['xxx', 'x0x', 'xxx'])->withItem(new FloorItem('throne', 1, 1, dir: 2))->toArray()] : []);
    }

    private static function json(int $status, mixed $data): Response
    {
        $r = MockResponse::envelope($data, MockResponse::meta(['page' => ['count' => is_array($data) && array_is_list($data) ? count($data) : 1, 'limit' => 50, 'next_cursor' => null]]));

        return new Response($status, $r->headers, $r->body);
    }

    private function client(MockTransport $t): Client
    {
        return Furni::client('test-key', transport: $t);
    }

    private function spec(): RoomSpec
    {
        return RoomSpec::plan(['xxx', 'x0x', 'xxx'])->withItem(new FloorItem('throne', 1, 1, dir: 2));
    }

    public function test_create_posts_the_spec_and_tells_new_from_existing(): void
    {
        $t = new MockTransport();
        $t->push(self::json(201, self::room()), self::json(200, self::room()));
        $c = $this->client($t);

        $first = $c->composedRooms()->create($this->spec(), customId: 'user:8172:draft-2', meta: ['title' => 'Beach hangout']);
        self::assertTrue($first->created);
        self::assertSame([self::ID, 'user:8172:draft-2', ['title' => 'Beach hangout']], [$first->room->id, $first->room->customId, $first->room->meta]);
        self::assertSame('https://api.furni.info/v1/render/room/'.self::ID.'.png', $first->room->png);
        self::assertNull($first->room->spec);
        self::assertSame('2026-08-07T15:12:40+00:00', $first->room->createdAt->format('c'));

        self::assertFalse($c->composedRooms()->create($this->spec())->created, 'an idempotent re-POST is a 200');

        $sent = $t->sent()[0];
        self::assertSame(['POST', 'https://api.furni.info/v1/rooms/composed', 'rooms.composed.create'], [$sent->method, $sent->url, $sent->operation]);
        self::assertSame('application/json', $sent->headers->get('Content-Type'));
        self::assertNotNull($sent->headers->get('Authorization'), 'a keyed write');
        self::assertSame(['spec' => $this->spec()->toArray(), 'custom_id' => 'user:8172:draft-2', 'meta' => ['title' => 'Beach hangout']], json_decode((string) $sent->body, true));
    }

    public function test_get_returns_the_spec_to_round_trip(): void
    {
        $t = new MockTransport();
        $t->push(self::json(200, self::room(true)));
        $room = $this->client($t)->composedRooms()->get(self::ID);
        self::assertSame($this->spec()->toArray(), $room->spec?->toArray());
        $last = $t->lastRequest();
        self::assertNotNull($last);
        self::assertSame(['GET', 'https://api.furni.info/v1/rooms/composed/'.self::ID], [$last->method, $last->url]);
    }

    public function test_list_pages_and_streams_with_the_custom_id_filter(): void
    {
        $t = new MockTransport(static function (Request $r): Response {
            $q = MockTransport::queryOf($r);
            $second = ($q['cursor'] ?? null) === 'c2';
            $data = $second ? [self::room(false, 'B'.str_repeat('0', 25))] : [self::room(false, 'A'.str_repeat('0', 25)), self::room(false, 'C'.str_repeat('0', 25))];
            $envelope = MockResponse::envelope($data, MockResponse::meta(['page' => ['count' => count($data), 'limit' => 200, 'next_cursor' => $second ? null : 'c2']]));

            return $envelope;
        });
        $c = $this->client($t);

        $ids = array_map(static fn($r) => $r->id[0], iterator_to_array($c->composedRooms()->stream('user:8172:draft-2'), false));
        self::assertSame(['A', 'C', 'B'], $ids);
        self::assertSame('user:8172:draft-2', MockTransport::queryOf($t->sent()[0])['custom_id']);
        self::assertSame('c2', MockTransport::queryOf($t->sent()[1])['cursor']);

        $page = $c->composedRooms()->page(limit: 9999);
        self::assertSame('200', MockTransport::queryOf($t->lastRequest() ?? throw new \LogicException())['limit'], 'clamped to the documented maximum');
        self::assertSame([2, 'c2'], [count($page['rooms']), $page['nextCursor']]);
    }

    public function test_delete_sends_a_delete(): void
    {
        $t = new MockTransport();
        $t->push(self::json(200, ['deleted' => true, 'id' => self::ID]));
        $this->client($t)->composedRooms()->delete(self::ID);
        self::assertSame(['DELETE', 'https://api.furni.info/v1/rooms/composed/'.self::ID], [$t->lastRequest()?->method, $t->lastRequest()?->url]);
    }

    public function test_server_refusals_have_their_types(): void
    {
        $cases = [
            [403, 'secret-key-required', SecretKeyRequiredException::class],
            [422, 'scene-too-large', SceneTooLargeException::class],
            [422, 'unknown-landscape', UnknownLandscapeException::class],
            [429, 'quota-exceeded', QuotaExceededException::class],
            [413, 'payload-too-large', PayloadTooLargeException::class],
            [404, 'unknown-room', NotFoundException::class],
        ];
        foreach ($cases as [$status, $slug, $class]) {
            $t = new MockTransport();
            $t->push(MockResponse::problem($status, $slug, 'no'));
            try {
                $this->client($t)->composedRooms()->create($this->spec());
                self::fail("{$slug} should throw");
            } catch (\Throwable $e) {
                self::assertInstanceOf($class, $e, $slug);
            }
        }
    }

    /** @return iterable<string, array{RoomSpec, ?string, ?array<array-key, mixed>, class-string<\Throwable>}> */
    public static function overLimits(): iterable
    {
        $base = RoomSpec::plan('x0');
        yield '2,001 items' => [$base->withItem(...array_fill(0, 2001, new FloorItem('a', 0, 0))), null, null, TooManyItemsException::class];
        yield '501 wall items' => [$base->withWallItem(...array_fill(0, 501, new WallItem('a', ':w=1,1 l=1,1 l'))), null, null, TooManyWallItemsException::class];
        yield 'a custom id with a space' => [$base, 'has space', null, InvalidCustomIdException::class];
        yield 'a custom id of 65 characters' => [$base, str_repeat('a', 65), null, InvalidCustomIdException::class];
        yield 'an empty custom id' => [$base, '', null, InvalidCustomIdException::class];
        yield 'meta over 2 KB' => [$base, null, ['k' => str_repeat('a', 2049)], MetaTooLargeException::class];
        yield 'meta that is a list' => [$base, null, ['a', 'b'], InvalidMetaException::class];
        yield '73 plan rows' => [RoomSpec::plan(array_fill(0, 73, '0')), null, null, \Furni\Exceptions\InvalidSpecException::class];
        yield 'a plan row of 73 tiles' => [RoomSpec::plan(str_repeat('0', 73)), null, null, \Furni\Exceptions\InvalidSpecException::class];
        yield 'a body over 512 KB' => [RoomSpec::plan(str_repeat('0', 600000)), null, null, PayloadTooLargeException::class];
    }

    /**
     * @param array<array-key, mixed>|null $meta
     * @param class-string<\Throwable>     $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('overLimits')]
    public function test_documented_limits_throw_the_servers_exceptions_before_any_request(RoomSpec $spec, ?string $customId, ?array $meta, string $class): void
    {
        $t = new MockTransport();
        try {
            $this->client($t)->composedRooms()->create($spec, $customId, $meta);
            self::fail('a limit should throw');
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e);
            self::assertStringContainsString('checked by the SDK before sending', $e->getMessage());
        }
        self::assertSame(0, $t->sentCount(), 'no cost-3 call is wasted');
    }

    public function test_the_limits_are_inclusive(): void
    {
        $t = new MockTransport();
        $t->push(self::json(201, self::room()));
        $spec = RoomSpec::plan(array_fill(0, 72, str_repeat('0', 72)))->withItem(...array_fill(0, 2000, new FloorItem('a', 0, 0)))->withWallItem(...array_fill(0, 500, new WallItem('a', ':w=1,1 l=1,1 l')));
        $this->client($t)->composedRooms()->create($spec, str_repeat('a', 64), ['k' => str_repeat('a', 2048 - 8)]);
        self::assertSame(1, $t->sentCount());
    }
}
