<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Events;

use Furni\Data\Events\Event;
use Furni\Enums\EventType;
use Furni\Furni;
use Furni\Hotel;
use Furni\Results\Market\Watermark;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The streams through their public entry points, answered by the stream examples:
 * users.friends.events, users.groups.events, users.rooms.events, groups.members.events, users.names,
 * users.mottos, users.levels, users.outfits, users.sessions, users.timeline, rooms.names,
 * rooms.owners, activity.feed.
 */
final class EventQueriesTest extends TestCase
{
    private const USER = 'hhnl-9f1c2a7e';

    private MockTransport $transport;

    private function nl(): \Furni\HotelContext
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../../Fixtures');

        return Furni::client('k', transport: $this->transport)->hotel(Hotel::NL);
    }

    private function lastUrl(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_every_entry_point_reaches_its_stream(): void
    {
        $nl = $this->nl();
        $user = $nl->users()->item(self::USER);
        $calls = [
            'users.friends.events' => static fn() => $user->friends()->events()->page(),
            'users.groups.events' => static fn() => $user->groups()->events()->page(),
            'users.rooms.events' => static fn() => $user->rooms()->events()->page(),
            'groups.members.events' => static fn() => $nl->groups()->item('g-hhnl-4f26b1c0')->members()->events()->page(),
            'users.names' => static fn() => $user->names()->page(),
            'users.mottos' => static fn() => $user->mottos()->page(),
            'users.levels' => static fn() => $user->levels()->page(),
            'users.outfits' => static fn() => $user->outfits()->page(),
            'users.sessions' => static fn() => $user->sessions()->page(),
            'users.timeline' => static fn() => $user->timeline()->page(),
            'rooms.names' => static fn() => $nl->rooms()->item('r-hhnl-88aa3d21')->names()->page(),
            'rooms.owners' => static fn() => $nl->rooms()->item('r-hhnl-88aa3d21')->owners()->page(),
            'activity.feed' => static fn() => $nl->activity()->page(),
        ];
        foreach ($calls as $operation => $call) {
            $page = $call();
            self::assertSame($operation, $this->transport->lastRequest()?->operation, $operation);
            self::assertNotCount(0, $page, "{$operation} serves its example");
        }
        self::assertSame(13, $this->transport->sentCount());
    }

    public function test_types_is_checked_against_the_stream_before_any_request(): void
    {
        $nl = $this->nl();
        $user = $nl->users()->item(self::USER);

        $user->timeline()->types(EventType::UserRenamed, EventType::UserLevelUp)->since(new \DateTimeImmutable('2026-09-01T12:00:00.5+02:00'))->page();
        self::assertStringContainsString('timeline?since=2026-09-01T10:00:00Z&types=user.renamed,user.level_up', $this->lastUrl(), 'whole UTC seconds');

        try {
            $user->friends()->events()->types(EventType::UserGroupJoined);
            self::fail('a friend stream never serves group events');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('users.friends.events never serves user.group_joined', $e->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        try {
            $nl->activity()->types(EventType::GroupMemberLeft);
        } finally {
            self::assertSame(1, $this->transport->sentCount(), 'refused locally');
        }
    }

    public function test_list_filters_do_not_leak_into_their_events(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->nl()->users()->item(self::USER)->friends()->filter(online: true)->events();
    }

    public function test_watch_catches_up_from_the_newest_detected_minus_the_settling_window(): void
    {
        $body = Fixtures::json('hotels.nl.users.hhnl-9f1c2a7e.timeline.json')['body'] ?? null;
        self::assertIsArray($body);
        $transport = new MockTransport(static fn() => MockResponse::json(200, $body));
        $timeline = Furni::client('k', transport: $transport)->hotel(Hotel::NL)->users()->item(self::USER)->timeline();

        $first = $timeline->watch()->poll();
        self::assertSame(['2026-08-15T09:00:00+00:00', '2026-09-10T11:00:00+00:00', '2026-09-14T03:20:10+00:00'], array_map(static fn(Event $e): string => $e->timing->detectedAt->format(DATE_ATOM), $first->events), 'oldest first');
        self::assertNull($first->since);
        self::assertSame('2026-09-14T03:18:10Z', $first->watermark?->toString(), 'newest detected_at minus 120 s');
        self::assertStringEndsWith('/timeline?limit=200', (string) $transport->lastRequest()?->url, 'the first poll walks the whole stream');

        $next = $timeline->watch(Watermark::fromString('2026-09-14T03:18:10Z'))->poll();
        self::assertStringContainsString('since=2026-09-14T03%3A18%3A10Z', (string) $transport->lastRequest()?->url);
        self::assertSame('2026-09-14T03:18:10Z', $next->watermark?->toString(), 'never earlier than the one it started from');
    }

    public function test_sessions_take_a_window(): void
    {
        $user = $this->nl()->users()->item(self::USER);

        $sessions = $user->sessions()->between('2026-09-16T00:00:00Z', '2026-09-18T00:00:00Z')->page();
        self::assertStringContainsString('sessions?from=2026-09-16T00:00:00Z&to=2026-09-18T00:00:00Z', $this->lastUrl());
        self::assertTrue($sessions->toArray()[0]->isOpen());
    }
}
