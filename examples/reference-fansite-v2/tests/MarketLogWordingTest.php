<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Data\Insights\Mover;
use Furni\Data\Market\MarketEvent;
use Furni\Enums\MarketEventType;
use Furni\Enums\MoverWindow;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MarketFixtures;
use Furni\Testing\StatsFixtures;
use PHPUnit\Framework\TestCase;

/**
 * lib/marketlog.php against every market event and mover in the SDK's fixtures: each type in its own
 * words, every change a window, a vanished offer never "sold", a sales figure only where Habbo
 * publishes one.
 */
final class MarketLogWordingTest extends TestCase
{
    private const FALLBACK = 'that this site doesn’t describe yet';

    /** @return list<MarketEvent> every event in the hotel log and the item logs, decoded through the SDK. */
    private static function events(): array
    {
        $nl = Furni::client('test', transport: MarketFixtures::transport())->hotel(Hotel::NL);
        $events = [...$nl->market()->events()->stream()];
        foreach (['throne', 'wf_ltdproto_act_toggle_state'] as $cn) {
            $events = [...$events, ...$nl->furni()->item($cn)->market()->events()->page()];
        }
        $events = array_values(array_filter($events, static fn($e): bool => $e instanceof MarketEvent));
        self::assertNotEmpty($events);

        return $events;
    }

    public function test_every_type_has_its_own_sentence_and_none_says_sold(): void
    {
        $seen = [];
        foreach (self::events() as $event) {
            $sentence = market_event_sentence($event);
            $seen[$event->type->value] = true;
            self::assertStringNotContainsString(self::FALLBACK, $sentence, $event->type->value);
            self::assertDoesNotMatchRegularExpression('~\b(sold|bought|purchased|removed by)\b~i', $sentence, 'a vanished offer is never said to have sold');
            if ($event->listing !== null) {
                self::assertStringContainsString('serial #'.number_format($event->listing->serial), $sentence);
            }
        }
        $types = array_map(static fn(MarketEventType $t): string => $t->value, array_filter(MarketEventType::cases(), static fn(MarketEventType $t): bool => $t !== MarketEventType::Unrecognized));
        self::assertSame([], array_values(array_diff($types, array_keys($seen))), 'the fixtures show every type');
    }

    public function test_offers_on_both_sides_are_more_or_fewer_and_prices_say_from_and_to(): void
    {
        foreach (self::events() as $event) {
            $sentence = market_event_sentence($event);
            match ($event->type) {
                MarketEventType::Listed => self::assertMatchesRegularExpression('~^More offers for .+: from \d+ to \d+ open offers?$~', $sentence),
                MarketEventType::Delisted => self::assertMatchesRegularExpression('~^Fewer offers for .+: from \d+ to \d+ open offers?$~', $sentence),
                MarketEventType::PriceDropped => self::assertMatchesRegularExpression('~price fell( from [\d,]+c to [\d,]+c)?$~', $sentence),
                MarketEventType::PriceRose => self::assertMatchesRegularExpression('~price rose( from [\d,]+c to [\d,]+c)?$~', $sentence),
                MarketEventType::OfferVanished => self::assertStringEndsWith('left the book', $sentence),
                default => self::assertNotSame('', $sentence),
            };
        }
    }

    public function test_an_unknown_type_gets_the_neutral_sentence(): void
    {
        $body = json_decode(MarketFixtures::eventsWithUnrecognizedType()->body, true);
        self::assertIsArray($body);
        $client = Furni::client('test', transport: new \Furni\Testing\MockTransport(static fn() => MarketFixtures::eventsWithUnrecognizedType()));
        $found = false;
        foreach ($client->hotel(Hotel::NL)->market()->events()->page() as $event) {
            if ($event instanceof MarketEvent && $event->type === MarketEventType::Unrecognized) {
                self::assertStringContainsString(self::FALLBACK, market_event_sentence($event));
                $found = true;
            }
        }
        self::assertTrue($found, 'the fixture still has an unknown type');
    }

    public function test_every_change_is_a_window_never_a_moment(): void
    {
        $withoutEarliest = 0;
        foreach (self::events() as $event) {
            $window = event_window($event->timing);
            if ($event->timing->earliest === null) {
                self::assertMatchesRegularExpression('~^by \d\d:\d\d UTC on \d+ \w+ \d{4}$~', $window);
                ++$withoutEarliest;
            } else {
                self::assertMatchesRegularExpression('~^between .+ and .+ UTC~', $window);
            }
            self::assertStringNotContainsString(' at ', $window);
        }
        self::assertSame('between 04:05 and 09:40 UTC on 17 Sep 2026', window_text(new \DateTimeImmutable('2026-09-17T04:05:00Z'), new \DateTimeImmutable('2026-09-17T09:40:00Z')));
        self::assertSame('between 16 Sep, 23:50 and 17 Sep, 00:10 UTC', window_text(new \DateTimeImmutable('2026-09-16T23:50:00Z'), new \DateTimeImmutable('2026-09-17T00:10:00Z')));
        self::assertStringContainsString('six hours late', market_log_note());
        self::assertStringContainsString('may have sold, expired or been withdrawn', market_log_note());
    }

    public function test_a_mover_shows_a_sales_figure_only_where_habbo_publishes_one(): void
    {
        $movers = Furni::client('test', transport: StatsFixtures::transport())->hotel(Hotel::NL)->market()->movers();
        foreach ([MoverWindow::Hours24, MoverWindow::Days7, MoverWindow::Days30] as $window) {
            foreach ($movers->filter(window: $window)->page() as $mover) {
                self::assertInstanceOf(Mover::class, $mover);
                $row = html_entity_decode(strip_tags(mover_row($mover)));
                self::assertMatchesRegularExpression('~[\d,]+c → [\d,]+c \([+−]\d+%\) over '.preg_quote(mover_window_label($window), '~').'~u', $row);
                if ($window === MoverWindow::Hours24) {
                    self::assertNull($mover->fromDay);
                    self::assertStringNotContainsString('Average on', $row, 'a 24-hour row names no days');
                    self::assertNull($mover->soldCountWindow);
                    self::assertStringNotContainsString('sold', $row);
                } else {
                    self::assertStringContainsString('Average on '.$mover->fromDay?->format('j M Y').' → average on '.$mover->toDay?->format('j M Y'), $row);
                }
                if ($window !== MoverWindow::Hours24 && $mover->soldCountWindow !== null) {
                    self::assertStringContainsString('sold over '.mover_window_label($window).' (Habbo’s daily figures)', $row);
                }
            }
        }
        self::assertSame('+85%', mover_change(0.85));
        self::assertSame('−23%', mover_change(-0.2333));
        self::assertSame('−40%', mover_change(-0.40));
        self::assertSame('+29%', mover_change(0.29));
        self::assertStringContainsString('isn’t applied', movers_24h_note());
    }
}
