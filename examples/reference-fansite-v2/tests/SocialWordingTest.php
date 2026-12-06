<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Enums\AvailabilityState;
use Furni\Meta\Meta;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * lib/social.php against every answer in the SDK's UserFixtures, so a state or reason the SDK adds
 * a fixture for cannot fall through to a vague sentence unnoticed.
 */
final class SocialWordingTest extends TestCase
{
    /** The catch-all sentences: correct, but each one means a case was not thought through. */
    private const FALLBACKS = [
        'Furni.info looked, and there is nothing here.',
        'Unknown: Furni.info can’t tell whether this is empty or hidden.',
        'Not collected: Furni.info doesn’t have this. That doesn’t mean there is none.',
        'Stale: this is older than it should be.',
        'Partial: some entries are missing.',
        'Not collected yet.',
        'Unknown.',
        'Partial.',
    ];

    public function test_every_fixture_availability_gets_its_own_words(): void
    {
        $seen = [];
        foreach (UserFixtures::all() as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if ($response->status !== 200 || ! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;   // a problem answer (403, 404, 400) has no availability: the SDK throws instead
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            $seen[$availability->state->value] = true;

            $notes = social_notes($availability);
            $expected = ($availability->state === AvailabilityState::Available ? 0 : 1) + ($availability->complete ? 0 : 1);
            self::assertCount($expected, $notes, $name);
            foreach ($notes as $note) {
                self::assertNotContains($note['text'], self::FALLBACKS, "{$name}: give “{$availability->reason}” its own sentence");
            }

            // A profile's or group's field groups: each missing or partial one says why.
            foreach ($availability->groups as $group => $state) {
                $note = group_note($state);
                if ($state->state === AvailabilityState::Available && $state->complete) {
                    self::assertNull($note, "{$name} {$group}");
                } else {
                    self::assertNotNull($note, "{$name} {$group}");
                    self::assertNotContains($note['text'], self::FALLBACKS, "{$name} {$group}: give “{$state->reason}” its own sentence");
                }
            }
        }
        // At least these: a state the SDK adds a fixture for is checked by the loop above, not refused here.
        self::assertSame([], array_diff(['available', 'indeterminate', 'known_empty', 'stale'], array_keys($seen)), 'the fixtures still cover these states');
    }

    public function test_not_collected_hidden_and_partial_never_read_as_none_or_a_total(): void
    {
        foreach (UserFixtures::all() as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if (! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            if (in_array($availability->state, [AvailabilityState::NotCollected, AvailabilityState::Indeterminate], true) || ! $availability->complete) {
                foreach (social_notes($availability) as $note) {
                    self::assertDoesNotMatchRegularExpression('~^(No|Owns no|In no) ~', $note['text'], "{$name}: not known is never “none”");
                }
            }
        }
    }

    public function test_a_missing_count_is_never_zero_and_a_partial_one_is_a_lower_bound(): void
    {
        self::assertSame('Not known', social_count(null, 'friend', 'friends', false));
        self::assertSame('Hidden or empty', social_count(null, 'friend', 'friends', false, 'Hidden or empty'));
        self::assertSame('0 friends', social_count(0, 'friend', 'friends', false));
        self::assertSame('at least 3 friends', social_count(3, 'friend', 'friends', true));
    }

    public function test_the_avatar_is_initials_never_a_picture(): void
    {
        self::assertStringContainsString('>LU<', avatar('Lurker'));
        self::assertStringContainsString('>PS<', avatar('Pixel Smith'));
        self::assertStringContainsString('>?<', avatar('.:.'));
        self::assertStringNotContainsString('<img', avatar('Lurker'));
        self::assertSame(avatar('Lurker'), avatar('Lurker'), 'the same Habbo always gets the same colour');
    }
}
