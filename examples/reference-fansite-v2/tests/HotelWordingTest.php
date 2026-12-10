<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Data\Hotels\PresencePoint;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PresenceBucket;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelData;
use Furni\Meta\Meta;
use Furni\Testing\HotelFixtures;
use PHPUnit\Framework\TestCase;

/**
 * lib/hotel.php against every answer in the SDK's HotelFixtures, so a state or reason the SDK adds
 * a fixture for cannot fall through to a vague sentence unnoticed.
 */
final class HotelWordingTest extends TestCase
{
    /** The catch-all sentences: correct, but each one means a case was not thought through. */
    private const FALLBACKS = [
        'Stale: this is older than it should be.',
        'Not collected: Furni.info doesn’t have this. That doesn’t mean there is none.',
        'Furni.info looked, and there is nothing here.',
        'Stale.',
        'Not collected yet.',
        'Stale: some of this is older than it should be.',
    ];

    public function test_every_fixture_availability_and_card_group_gets_its_own_words(): void
    {
        $seen = [];
        foreach (HotelFixtures::all() as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if ($response->status !== 200 || ! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            $seen[$availability->state->value] = true;

            $notes = hotel_notes($availability);
            self::assertCount($availability->state === AvailabilityState::Available ? 0 : 1, $notes, $name);
            foreach ($notes as $note) {
                self::assertNotContains($note['text'], self::FALLBACKS, "{$name}: give “{$availability->reason}” its own sentence");
            }
            foreach ($availability->groups as $group => $state) {
                if (str_starts_with($name, 'hotels')) {
                    // The list: one state per group for all nine hotels.
                    $notes = hotel_list_notes($group, $state);
                    self::assertCount(($state->state === AvailabilityState::Stale ? 1 : 0) + ($state->complete ? 0 : 1), $notes, "{$name} {$group}");
                    foreach ($notes as $note) {
                        self::assertNotContains($note['text'], self::FALLBACKS, "{$name} {$group}");
                        self::assertStringNotContainsString(' is missing for some hotels.', $note['text'], "{$name} {$group}: give “{$state->reason}” its own sentence");
                    }

                    continue;
                }
                $note = hotel_group_note($state);
                if ($state->state === AvailabilityState::Available) {
                    self::assertNull($note, "{$name} {$group}");
                } else {
                    self::assertNotNull($note, "{$name} {$group}");
                    self::assertNotContains($note['text'], self::FALLBACKS, "{$name} {$group}: give “{$state->reason}” its own sentence");
                }
            }
        }
        self::assertSame([], array_diff(['available', 'known_empty', 'not_collected', 'stale'], array_keys($seen)), 'the fixtures still cover these states');
    }

    public function test_presence_is_three_layers_and_never_the_number_of_players_online(): void
    {
        $client = Furni::client('test', transport: HotelFixtures::transport());
        $snapshot = $client->hotels()->with(HotelData::Presence)->get(Hotel::NL)->presence;

        $layers = presence_layers($snapshot);
        self::assertSame(['Confirmed online', 'Estimated online', 'In open public rooms'], array_column($layers, 'label'));
        $all = implode(' ', array_merge(array_column($layers, 'value'), array_column($layers, 'note')));
        self::assertStringNotContainsStringIgnoringCase('players online', $all);
        // The logout window is the snapshot's own window_s (schema 01 /presence Caveats), not a number typed here.
        self::assertStringContainsString(plural(intdiv($snapshot->online->windowSeconds, 60), 'minute', 'minutes'), $layers[0]['note']);
    }

    public function test_an_empty_bucket_is_not_thin_and_an_open_one_is_never_judged(): void
    {
        $client = Furni::client('test', transport: HotelFixtures::transport());
        $points = $client->hotel(Hotel::NL)->presence()->history()->between('2026-09-17T18:00:00Z', '2026-09-17T21:00:00Z')->bucket(PresenceBucket::Hour)->page()->toArray();

        self::assertSame([false, false, false], array_map(static fn(PresencePoint $p): bool => presence_point_thin($p), $points), 'full, empty (a gap said otherwise), open');
    }

    public function test_the_collection_lanes_have_names_including_the_market_boards(): void
    {
        self::assertSame('Deals', dataset_label('deals'));
        self::assertSame('Trending', dataset_label('trending'));
        self::assertSame('Trading volume', dataset_label('volume'));
        self::assertSame('Price movers', dataset_label('movers'));
        self::assertSame('Market prices', dataset_label('prices'));
        self::assertSame('some_new_dataset', dataset_label('some_new_dataset'), 'an unknown name is shown as sent');
    }
}
