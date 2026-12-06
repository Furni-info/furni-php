<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Events;

use Furni\Data\Events\Event;
use Furni\Data\Users\Session;
use Furni\Enums\EventType;
use Furni\Enums\ProvenanceKind;
use Furni\Enums\TimingBasis;
use Furni\Hydration\Reader;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The models, hydrated from the stream examples (tests/Fixtures; invented people only).
 */
final class EventDataTest extends TestCase
{
    /** @return list<Event> */
    private static function events(string $fixture): array
    {
        $out = [];
        foreach (Fixtures::data($fixture) as $row) {
            self::assertIsArray($row);
            $out[] = Event::fromReader(Reader::of($row));
        }

        return $out;
    }

    public function test_a_timeline_mixes_types_and_says_what_each_carries(): void
    {
        [$removed, $joined, $acquired] = self::events('hotels.nl.users.hhnl-9f1c2a7e.timeline');

        self::assertSame([EventType::UserFriendRemoved, EventType::UserGroupJoined, EventType::UserRoomAcquired], [$removed->type, $joined->type, $acquired->type]);
        self::assertTrue($removed->isRemoval(), 'a removal never asserts a cause');
        self::assertFalse($joined->isRemoval());
        self::assertSame(['Example-Ana', 'Example-Copperwind', null], [$removed->subject->name, $removed->object?->name, $removed->after]);
        self::assertSame('2026-08-07T09:12:00+00:00', $removed->before?->since?->format(DATE_ATOM));
        self::assertSame(TimingBasis::MissedTwice, $removed->timing->basis);
        self::assertNull($joined->after?->isAdmin, 'the role at the time is not recorded (V1)');
        self::assertSame('2019-03-02T17:44:10+00:00', $acquired->after?->createdAt?->format(DATE_ATOM));
        self::assertSame([ProvenanceKind::Observed, 'furni'], [$acquired->provenance->kind, $acquired->provenance->source]);
    }

    public function test_one_type_streams(): void
    {
        [$renamed] = self::events('hotels.nl.users.hhnl-9f1c2a7e.names');
        [$motto] = self::events('hotels.nl.users.hhnl-9f1c2a7e.mottos');
        [$level] = self::events('hotels.nl.users.hhnl-9f1c2a7e.levels');
        [$outfit] = self::events('hotels.nl.users.hhnl-9f1c2a7e.outfits');
        [$owner] = self::events('hotels.nl.rooms.r-hhnl-88aa3d21.owners');

        self::assertSame(['Example-Anah', 'Example-Ana'], [$renamed->before?->name, $renamed->after?->name]);
        self::assertSame(['building things', 'archive:v1'], [$motto->after?->motto, $motto->provenance->source]);
        self::assertSame([40, 41, 128400], [$level->before?->level, $level->after?->level, $level->after?->experience]);
        $parts = $outfit->after->parts ?? [];
        self::assertCount(1, $parts);
        self::assertSame('clothing_nt_shortfluffy', $parts[0]->classname());
        self::assertNull($parts[0]->price, 'event parts carry no price');
        self::assertSame('Example-Ana', $owner->after?->owner?->name);
    }

    public function test_the_activity_feed_carries_the_smaller_variants(): void
    {
        [$badge, $outfit, $online] = self::events('hotels.nl.activity');

        self::assertSame(['NL0FC', 'NL0FC'], [$badge->after?->code, $badge->object?->id]);
        self::assertNotNull($outfit->after?->figure);
        self::assertNull($outfit->after->parts, 'the feed carries the figure without parts');
        self::assertSame([EventType::UserCameOnline, false, true], [$online->type, $online->before?->online, $online->after?->online]);
    }

    public function test_an_unknown_type_is_kept_not_refused(): void
    {
        $row = Fixtures::data('hotels.nl.users.hhnl-9f1c2a7e.names')[0];
        self::assertIsArray($row);
        $row['type'] = 'user.hat_tipped';

        $event = Event::fromReader(Reader::of($row));
        self::assertSame(EventType::Unrecognized, $event->type);
        self::assertSame('user.hat_tipped', $event->raw()['type']);
        self::assertSame('Example-Ana', $event->subject->name, 'still renders its subject');
    }

    public function test_sessions(): void
    {
        $sessions = [];
        foreach (Fixtures::data('hotels.nl.users.hhnl-9f1c2a7e.sessions') as $row) {
            self::assertIsArray($row);
            $sessions[] = Session::fromReader(Reader::of($row));
        }
        [$open, $closed] = $sessions;

        self::assertTrue($open->isOpen());
        self::assertSame([null, 360], [$open->durationSeconds, $open->precisionSeconds]);
        self::assertSame(9490, $closed->durationSeconds);
    }
}
