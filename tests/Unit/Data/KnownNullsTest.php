<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Data;

use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\PriceSort;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use Furni\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The fields that became known nulls (profile progression), shared figure sets, the
 * price head's `verified_at`, and the `{}` a known-empty object is served as.
 */
final class KnownNullsTest extends TestCase
{
    /** @param array<array-key, mixed> $body */
    private static function answering(array $body): MockTransport
    {
        return new MockTransport(static fn() => MockResponse::json(200, $body));
    }

    /** @return array<array-key, mixed> */
    private static function body(string $fixture): array
    {
        $json = Fixtures::json($fixture);
        $body = $json['body'] ?? $json;

        return is_array($body) ? $body : self::fail("{$fixture} has no body");
    }

    public function test_a_shared_figure_set_lists_its_candidates_and_names_no_single_item(): void
    {
        $body = self::body('figures/decoded.json');
        $shared = [['kind' => 'clothing', 'id' => 'clothing_fx_cap_red', 'name' => 'Pet (rood)'], ['kind' => 'clothing', 'id' => 'clothing_fx_cap_blue', 'name' => 'Pet (blauw)']];
        $body = Fixtures::with($body, 'data.parts.0.furni', null);
        $body = Fixtures::with($body, 'data.parts.0.furni_candidates', $shared);
        $body = Fixtures::with($body, 'data.parts.0.part_name', null);
        $body = Fixtures::with($body, 'data.parts.0.colors', null);
        $client = Furni::client('test-key', transport: self::answering($body));

        $part = $client->figures()->decode('hr-3871-45')->parts[0];

        self::assertNull($part->furni, 'several items hold the set: none is named');
        self::assertNull($part->classname());
        self::assertSame(['clothing_fx_cap_red', 'clothing_fx_cap_blue'], array_map(static fn($ref): string => $ref->id, $part->furniCandidates));
        self::assertNull($part->partName, 'the figure data does not hold the part type');
        self::assertNull($part->colors, 'the palette cannot resolve the colours, which is not []');
    }

    public function test_one_holder_is_both_the_item_and_the_only_candidate(): void
    {
        $client = Furni::client('test-key', transport: self::answering(self::body('figures/decoded.json')));

        $hair = $client->figures()->decode('hr-3871-45')->parts[0];

        self::assertSame('clothing_harajukuhair', $hair->furni?->id);
        self::assertSame(['clothing_harajukuhair'], array_map(static fn($ref): string => $ref->id, $hair->furniCandidates));
    }

    public function test_a_wardrobe_row_on_a_shared_set_and_without_a_resolvable_colour(): void
    {
        $body = self::body('hotels.nl.users.hhnl-9f1c2a7e.wardrobe.json');
        $body = Fixtures::with($body, 'data.0.furni', null);
        $body = Fixtures::with($body, 'data.0.furni_candidates', [['kind' => 'clothing', 'id' => 'clothing_a', 'name' => 'A'], ['kind' => 'clothing', 'id' => 'clothing_b', 'name' => 'B']]);
        $body = Fixtures::with($body, 'data.0.colors', null);
        $client = Furni::client('test-key', transport: self::answering($body));

        $row = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->wardrobe()->page()->first();

        self::assertNotNull($row);
        self::assertSame([null, ['clothing_a', 'clothing_b'], null], [$row->furni, array_map(static fn($ref): string => $ref->id, $row->furniCandidates), $row->colors]);
    }

    public function test_a_price_head_carries_its_last_look_or_null_behind_g1(): void
    {
        $body = self::body('hotels.nl.market.prices.json');
        $body = Fixtures::with($body, 'data.0.freshness.verified_at', '2026-09-28T10:12:00Z');
        $transport = self::answering($body);
        $client = Furni::client('test-key', transport: $transport);

        $rows = $client->hotel(Hotel::NL)->market()->prices()->sortBy(PriceSort::VerifiedAtDesc)->page()->toArray();

        self::assertSame('2026-09-28T10:12:00+00:00', $rows[0]->head->verifiedAt?->format('c'));
        self::assertNull($rows[1]->head->verifiedAt, 'not supplied yet: null, which says nothing about the head');
        $sent = $transport->lastRequest();
        self::assertInstanceOf(Request::class, $sent);
        self::assertStringContainsString('sort=-verified_at', $sent->url);
    }

    public function test_progression_values_and_an_achievement_name_can_be_known_nulls(): void
    {
        $profile = self::body('hotels.nl.users.hhnl-9f1c2a7e.json');
        foreach (['level', 'level_percent', 'experience', 'star_gems'] as $field) {
            $profile = Fixtures::with($profile, "data.progression.{$field}", null);
        }
        $client = Furni::client('test-key', transport: self::answering($profile));
        $progression = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->get()->progression;
        self::assertNotNull($progression);
        self::assertSame([null, null, null, null], [$progression->level, $progression->levelPercent, $progression->experience, $progression->starGems], 'Habbo published none: null, never 0');

        $achievements = Fixtures::with(self::body('hotels.nl.users.hhnl-9f1c2a7e.achievements.json'), 'data.achievements.0.name', null);
        $client = Furni::client('test-key', transport: self::answering($achievements));
        self::assertNull($client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->achievements()->get()->achievements[0]->name, 'never a placeholder');
    }

    public function test_known_empty_achievements_served_as_an_empty_object(): void
    {
        $body = ['data' => new \stdClass(), 'meta' => MockResponse::meta(['hotel' => 'nl', 'availability' => ['state' => 'known_empty', 'reason' => 'no-progress'], 'page' => ['count' => 0, 'limit' => 100, 'next_cursor' => null, 'total' => 0]])];
        $client = Furni::client('test-key', transport: self::answering($body));
        $user = $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC);

        $all = $user->achievements()->get();
        self::assertCount(0, $all);
        self::assertNull($all->totalScore, 'no progress, so no total either');

        $page = $user->achievements()->page();
        self::assertCount(0, $page);
        self::assertSame(\Furni\Enums\Emptiness::KnownEmpty, $page->emptiness());
    }

    public function test_an_empty_object_is_only_nothing_under_known_empty(): void
    {
        $body = ['data' => new \stdClass(), 'meta' => MockResponse::meta(['hotel' => 'nl', 'page' => ['count' => 0, 'limit' => 100, 'next_cursor' => null]])];
        $client = Furni::client('test-key', transport: self::answering($body));

        $this->expectException(\Furni\Exceptions\UnexpectedResponseException::class);
        $client->hotel(Hotel::NL)->users()->item(UserFixtures::PUBLIC)->achievements()->get();
    }
}
