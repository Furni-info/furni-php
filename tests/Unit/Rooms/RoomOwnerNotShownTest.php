<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Rooms;

use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/** a room whose owner is not shown is still served, with `owner` and `ownerCard` null. */
final class RoomOwnerNotShownTest extends TestCase
{
    public function test_a_room_without_its_owner_shown(): void
    {
        $body = json_decode(UserFixtures::room()->body, true);
        self::assertIsArray($body);
        self::assertIsArray($body['data'] ?? null);
        $data = $body['data'];
        self::assertArrayHasKey('owner_card', $data);
        $data['owner'] = null;
        $data['owner_card'] = null;
        $body['data'] = $data;
        $client = Furni::client('test-key', transport: new MockTransport(static fn() => MockResponse::json(200, $body)));

        $room = $client->hotel(Hotel::NL)->rooms()->item(UserFixtures::ROOM)->get();

        self::assertNull($room->ownerCard, 'not shown, and nothing more specific');
        self::assertNull($room->summary->owner);
        self::assertSame(UserFixtures::ROOM, $room->summary->roomId, 'the room itself is still served');
    }
}
