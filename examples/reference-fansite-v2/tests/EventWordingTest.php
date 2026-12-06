<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Data\Events\Event;
use Furni\Enums\AvailabilityState;
use Furni\Enums\EventType;
use Furni\Enums\TimingBasis;
use Furni\Furni;
use Furni\Hotel;
use Furni\Meta\Meta;
use Furni\Testing\EventFixtures;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * lib/events.php against every answer and every event in the SDK's EventFixtures: removals never
 * state a cause, a first sighting is never worded as the date something happened, and every type
 * and reason gets its own sentence.
 */
final class EventWordingTest extends TestCase
{
    /** Words that would give a removal a cause Furni.info never saw. */
    private const CAUSES = ['sold', 'kicked', 'deleted', 'removed by', 'unfriended', 'banned', 'quit', 'left the', 'blocked', 'traded'];

    private const FALLBACKS = [
        'Furni.info looked, and there is nothing here.',
        'Unknown: Furni.info can’t tell whether this is empty or hidden.',
        'Not collected: Furni.info doesn’t have this. That doesn’t mean there is none.',
        'Stale: this is older than it should be.',
        'Partial: some entries are missing.',
    ];

    private static function client(): Client
    {
        return Furni::client('test', transport: EventFixtures::transport());
    }

    /** @return list<Event> every event the fixtures serve, on every stream a page here reads */
    private static function allEvents(): array
    {
        $nl = self::client()->hotel(Hotel::NL);
        $user = $nl->users()->item(UserFixtures::PUBLIC);
        $first = $user->timeline()->page();
        $pages = [
            $first,
            $user->timeline()->page(cursor: $first->nextCursor),
            $nl->groups()->item(UserFixtures::GROUP)->members()->events()->page(),
            $nl->rooms()->item(UserFixtures::ROOM)->names()->page(),
            $nl->rooms()->item(UserFixtures::ROOM)->owners()->page(),
            $nl->rooms()->item(UserFixtures::LOST_ROOM)->owners()->page(),
            $nl->activity()->page(),
        ];
        $events = [];
        foreach ($pages as $page) {
            foreach ($page as $event) {
                self::assertInstanceOf(Event::class, $event);
                $events[] = $event;
            }
        }

        return $events;
    }

    public function test_every_fixture_availability_gets_its_own_words(): void
    {
        foreach (EventFixtures::all() as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if ($response->status !== 200 || ! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            $notes = event_notes($availability);
            self::assertCount(($availability->state === AvailabilityState::Available ? 0 : 1) + ($availability->complete ? 0 : 1), $notes, $name);
            foreach ($notes as $note) {
                self::assertNotContains($note['text'], self::FALLBACKS, "{$name}: give “{$availability->reason}” its own sentence");
            }
        }
    }

    public function test_every_event_type_is_described_and_removals_never_state_a_cause(): void
    {
        $types = [];
        foreach (self::allEvents() as $event) {
            $types[$event->type->value] = true;
            foreach ([false, true] as $withSubject) {
                $sentence = strip_tags(event_sentence($event, $withSubject));
                self::assertStringNotContainsString('doesn’t describe yet', $sentence, $event->type->value);
                if ($event->isRemoval()) {
                    self::assertMatchesRegularExpression('~\b[Nn]o longer\b~', $sentence, "{$event->type->value}: “no longer …”");
                    foreach (self::CAUSES as $cause) {
                        self::assertStringNotContainsStringIgnoringCase($cause, $sentence.' '.strip_tags(event_when($event->timing)), "{$event->type->value} states no cause");
                    }
                }
            }
        }
        $missing = array_diff(array_column(array_filter(EventType::cases(), static fn(EventType $t): bool => $t !== EventType::Unrecognized), 'value'), array_keys($types));
        self::assertSame([], array_values($missing), 'the fixtures still show every type');
    }

    public function test_a_first_sighting_is_never_worded_as_when_it_happened(): void
    {
        foreach (self::allEvents() as $event) {
            if ($event->timing->basis !== TimingBasis::FirstSighting) {
                continue;
            }
            $when = strip_tags(event_when($event->timing));
            self::assertMatchesRegularExpression('~^(first seen between|already there when Furni\.info first looked)~', $when, $event->type->value);
            self::assertDoesNotMatchRegularExpression('~\b(joined on|became friends on|earned|since)\b~', strip_tags(event_sentence($event)).' '.$when);
        }
    }

    public function test_became_is_said_only_of_a_change_seen_between_two_looks(): void
    {
        $seen = 0;
        foreach (self::allEvents() as $event) {
            foreach ([false, true] as $withSubject) {
                if (preg_match('~\b[Bb]ecame\b~', strip_tags(event_sentence($event, $withSubject))) === 1) {
                    self::assertSame(TimingBasis::Confirmed, $event->timing->basis, "{$event->type->value}: “became” claims a change, so only on basis confirmed");
                    $seen++;
                }
            }
        }
        self::assertGreaterThan(0, $seen, 'the fixtures still show an admin gained');
    }

    public function test_a_missing_lower_bound_is_never_made_up(): void
    {
        foreach (self::allEvents() as $event) {
            if ($event->timing->earliest === null) {
                self::assertStringNotContainsString(' between ', strip_tags(event_when($event->timing)), $event->type->value);
            }
        }
    }

    public function test_badges_already_held_at_the_first_look_are_one_line(): void
    {
        $rows = event_rows(self::client()->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->timeline()->page(cursor: self::client()->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->timeline()->page()->nextCursor));
        $batches = array_values(array_filter($rows, 'is_array'));

        self::assertCount(1, $batches);
        self::assertCount(3, $batches[0]);
        self::assertStringContainsString('3 badges already held when Furni.info first collected them', event_row($batches[0]));
    }

    public function test_an_unknown_type_is_described_as_such_never_an_error(): void
    {
        $client = Furni::client('test', transport: (new MockTransport())->push(EventFixtures::timelineWithUnrecognizedType()));
        $events = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->timeline()->page()->toArray();
        $unknown = array_values(array_filter($events, static fn(Event $e): bool => $e->type === EventType::Unrecognized));

        self::assertNotEmpty($unknown);
        self::assertStringContainsString('A change this site doesn’t describe yet', event_sentence($unknown[0]));
    }
}
