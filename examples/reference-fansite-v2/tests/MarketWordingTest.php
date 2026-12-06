<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Data\Market\PriceRow;
use Furni\Enums\AvailabilityState;
use Furni\Enums\PriceState;
use Furni\Furni;
use Furni\Hotel;
use Furni\Meta\Meta;
use Furni\Testing\MarketFixtures;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * lib/market.php against every answer in the SDK's MarketFixtures, so a state or reason the SDK
 * adds a fixture for cannot fall through to a vague sentence unnoticed.
 */
final class MarketWordingTest extends TestCase
{
    /** The catch-all sentences: correct, but each one means a case was not thought through. */
    private const FALLBACKS = [
        'Stale: this is older than it should be.',
        'Furni.info knows there is nothing here.',
        'Not collected yet: Furni.info doesn’t have this data. That doesn’t mean there is none.',
        'Incomplete: some entries are missing.',
        'Not covered: Furni.info doesn’t collect this here. That doesn’t mean there is none.',
    ];

    public function test_every_fixture_availability_gets_its_own_words(): void
    {
        $seen = [];
        foreach (MarketFixtures::all() as $name => ['response' => $response]) {
            $body = json_decode($response->body, true);
            if ($response->status !== 200 || ! is_array($body) || ! is_array($body['meta'] ?? null)) {
                continue;   // a problem answer (503) has no availability: the SDK throws instead
            }
            $availability = Meta::fromArray($body['meta'])->availability;
            $notes = availability_notes($availability);
            $seen[$availability->state->value] = true;

            $expected = ($availability->state === AvailabilityState::Available ? 0 : 1) + ($availability->complete ? 0 : 1);
            self::assertCount($expected, $notes, $name);
            foreach ($notes as $note) {
                self::assertNotContains($note['text'], self::FALLBACKS, "{$name}: give “{$availability->reason}” its own sentence");
            }
        }
        // At least these: a state the SDK adds a fixture for is checked by the loop above, not refused here.
        self::assertSame([], array_diff(['available', 'known_empty', 'not_collected', 'stale'], self::sortedKeys($seen)), 'the fixtures still cover these states');
    }

    public function test_price_history_gaps_are_never_worded_as_no_sales_or_as_zero(): void
    {
        $texts = [];
        foreach (['historyStale', 'historyHourlyNotCollected', 'historyHourlyNotObserved', 'historyDailyNotCollected', 'historyNoActivity'] as $builder) {
            $body = json_decode(MarketFixtures::{$builder}()->body, true);
            self::assertIsArray($body);
            self::assertIsArray($body['meta']);
            $notes = availability_notes(Meta::fromArray($body['meta'])->availability);
            self::assertCount(1, $notes, $builder);
            $texts[$builder] = $notes[0]['text'];
        }

        foreach ($texts as $builder => $text) {
            self::assertDoesNotMatchRegularExpression('~\bno sales\b|\bnothing sold\b|\b0 (?:sold|sales)\b~i', $text, $builder);
        }
        self::assertStringContainsString('says nothing about whether anything sold', $texts['historyDailyNotCollected']);
        self::assertStringContainsString('newest hours may be missing', $texts['historyStale']);
        self::assertStringStartsWith('Not observed', $texts['historyHourlyNotObserved'], 'not observed is not "not listed"');
        // no hourly point means no look, never "not on the market".
        self::assertStringContainsString('didn’t look at this item', $texts['historyHourlyNotObserved']);
        self::assertStringNotContainsString('see this item on the market', $texts['historyHourlyNotObserved']);
    }

    public function test_a_hotel_whose_book_is_not_swept_is_not_covered_not_an_outage(): void
    {
        // MarketFixtures has no not_covered answer, so this one is built from a real fixture's meta.
        $body = json_decode(MarketFixtures::book()->body, true);
        self::assertIsArray($body);
        self::assertIsArray($body['meta']);
        $body['meta']['availability'] = ['state' => 'not_covered', 'reason' => 'hotel-offer-book-not-collected'];

        $notes = availability_notes(Meta::fromArray($body['meta'])->availability);

        self::assertSame(['not-covered'], array_column($notes, 'kind'));
        self::assertNotContains($notes[0]['text'], self::FALLBACKS);
        self::assertStringNotContainsString('right now', $notes[0]['text'], 'nothing will turn up by trying again');
    }

    public function test_a_stale_incomplete_answer_says_both(): void
    {
        $body = json_decode(MarketFixtures::bookStaleIncomplete()->body, true);
        self::assertIsArray($body);
        self::assertIsArray($body['meta']);

        $kinds = array_column(availability_notes(Meta::fromArray($body['meta'])->availability), 'kind');

        self::assertSame(['stale', 'incomplete'], $kinds);
    }

    public function test_only_a_priced_head_shows_a_price(): void
    {
        // One client per answer: the same query twice on one client is answered from its cache.
        $rows = [];
        foreach ([MarketFixtures::prices(), MarketFixtures::pricesWithUnrecognizedState()] as $answer) {
            $client = Furni::client('test', transport: (new MockTransport())->push($answer));
            array_push($rows, ...$client->hotel(Hotel::NL)->market()->prices()->page());
        }

        $views = [];
        foreach ($rows as $row) {
            self::assertInstanceOf(PriceRow::class, $row);
            $views[$row->head->state->name] = price_head_view($row->head, Hotel::NL);
        }

        self::assertSame(
            ['Priced' => '380 credits', 'NoOffers' => 'No offers', 'Unknown' => 'Stock unknown', 'Expired' => 'Expired', 'Unrecognized' => 'Unavailable'],
            array_map(static fn(array $v): string => $v['value'], $views),
        );
        foreach ($views as $state => $view) {
            if (! in_array($state, ['Priced', 'NoOffers'], true)) {
                self::assertDoesNotMatchRegularExpression('~\\d~', $view['value'].$view['note'], "{$state} shows no number at all");
            }
        }
        self::assertStringContainsString('isn’t zero', price_head_view($rows[2]->head, Hotel::NL)['note']);
        self::assertSame('Never priced here', price_head_view(null, Hotel::DE)['value']);
        self::assertSame(PriceState::cases(), array_map(static fn(string $name): PriceState => constant(PriceState::class.'::'.$name), array_keys($views)), 'every PriceState is covered');
    }

    /**
     * @param array<string, true> $keys
     *
     * @return list<string>
     */
    private static function sortedKeys(array $keys): array
    {
        $keys = array_keys($keys);
        sort($keys);

        return $keys;
    }
}
