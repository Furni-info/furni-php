<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Client;
use Furni\Data\Figures\OutfitPart;
use Furni\Data\Users\UserProgression;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Testing\UserFixtures;
use PHPUnit\Framework\TestCase;

/**
 * A figure Habbo didn't publish, a part type the figure data lacks (A30), and a set several items
 * share (A25) each read as what they are: never 0, never an empty cell, never "a base part", and
 * never one item guessed. The SDK's fixtures, with those fields changed, go through the SDK itself.
 */
final class NullableProfileWordingTest extends TestCase
{
    private const ID = 'hhnl-9f1c2a7e';

    /**
     * A fixture's answer with its data changed: the change gets and returns the data object.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private static function client(Response $fixture, callable $change): Client
    {
        $body = json_decode($fixture->body, true);
        self::assertIsArray($body);
        self::assertIsArray($body['data']);
        /** @var array<string, mixed> $data */
        $data = $body['data'];
        $body['data'] = $change($data);

        return Furni::client('test', transport: (new MockTransport())->push(MockResponse::json(200, $body)));
    }

    /** @param array<string, int|null> $fields */
    private static function progression(array $fields): UserProgression
    {
        $client = self::client(UserFixtures::profile(), static function (array $d) use ($fields): array {
            self::assertIsArray($d['progression']);
            $d['progression'] = $fields + $d['progression'];

            return $d;
        });
        $progression = $client->hotel(Hotel::NL)->users()->item(self::ID)->get()->progression;
        self::assertInstanceOf(UserProgression::class, $progression);

        return $progression;
    }

    /**
     * The outfit fixture with each part's fields changed by part type.
     *
     * @param array<string, array<string, mixed>> $byPart
     * @return array<string, OutfitPart>
     */
    private static function parts(array $byPart): array
    {
        $client = self::client(UserFixtures::outfit(), static function (array $d) use ($byPart): array {
            self::assertIsArray($d['parts']);
            $parts = [];
            foreach ($d['parts'] as $part) {
                self::assertIsArray($part);
                self::assertIsString($part['part']);
                $parts[] = ($byPart[$part['part']] ?? []) + $part;
            }
            $d['parts'] = $parts;

            return $d;
        });
        $outfit = $client->hotel(Hotel::NL)->users()->item(self::ID)->outfit()->get();
        $parts = [];
        foreach ($outfit->parts as $part) {
            $parts[$part->part] = $part;
        }

        return $parts;
    }

    public function test_figures_habbo_did_not_publish_read_not_published_never_zero(): void
    {
        $none = self::progression(['level' => null, 'level_percent' => null, 'experience' => null, 'star_gems' => null]);
        self::assertSame(['level' => 'not published', 'experience' => 'not published', 'starGems' => 'not published'], progression_facts($none));

        self::assertSame('41', progression_facts(self::progression(['level_percent' => null]))['level'], 'a level without a percentage is the level alone');
    }

    public function test_published_figures_read_as_before(): void
    {
        self::assertSame(['level' => '41 (62% to the next)', 'experience' => '128,400', 'starGems' => '12'], progression_facts(self::progression([])));
    }

    public function test_a_part_type_the_figure_data_lacks_and_a_shared_set_are_said_as_such(): void
    {
        $parts = self::parts([
            'hd' => ['part_name' => null],   // A30: the figure data lacks the part type
            // A25: two items share the set, so there is no single item
            'ch' => ['furni' => null, 'furni_candidates' => [
                ['kind' => 'clothing', 'id' => 'clothing_r19_leatherjacket', 'name' => 'Leren Jack'],
                ['kind' => 'clothing', 'id' => 'clothing_r19_leatherjacket_b', 'name' => 'Leren Jack B'],
            ]],
        ]);

        self::assertSame('Part “hd”', outfit_part_name($parts['hd']));
        self::assertStringContainsString('no catalogue item', outfit_part_item($parts['hd']));

        $shared = strip_tags(outfit_part_item($parts['ch']));
        self::assertStringContainsString('one of Leren Jack, Leren Jack B', $shared);
        self::assertStringNotContainsString('base part', $shared);
        self::assertNotNull($parts['ch']->price, 'A26: a shared set can still carry a price');
        self::assertStringContainsString('not a claim of which is worn', outfit_shared_price_note($parts['ch']));
        self::assertSame('', outfit_shared_price_note($parts['hr']), 'a single item needs no note');

        self::assertSame('Hair', outfit_part_name($parts['hr']), 'a named part is unchanged');
        self::assertStringContainsString('clothing_nt_shortfluffy', outfit_part_item($parts['hr']), 'a single item is still its link');
    }
}
