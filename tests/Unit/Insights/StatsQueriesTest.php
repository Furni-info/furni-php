<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Insights;

use Furni\Board;
use Furni\Enums\PopularityLabel;
use Furni\Enums\RefKind;
use Furni\Furni;
use Furni\Hotel;
use Furni\HotelContext;
use Furni\PopularityMetric;
use Furni\Testing\MockTransport;
use Furni\WearerSort;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The clothing statistics and leaderboards on a hotel context, answered by the schema 07 and 05
 * examples: clothing.popularity, clothing.colors, clothing.wearers, clothing.popular,
 * insights.leaderboards.
 */
final class StatsQueriesTest extends TestCase
{
    private MockTransport $transport;

    private function nl(): HotelContext
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('k', transport: $this->transport)->hotel(Hotel::NL);
    }

    private function last(): string
    {
        return rawurldecode((string) $this->transport->lastRequest()?->url);
    }

    public function test_one_items_popularity_colours_and_wearers(): void
    {
        $item = $this->nl()->clothing()->item('clothing_harajukuhair');

        $result = $item->popularity()->get();
        self::assertSame('clothing.popularity', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/clothing/clothing_harajukuhair/popularity?hotel=nl', $this->last());
        $p = $result->popularity;
        self::assertSame([22524, 7557, 90, 12, 743, PopularityLabel::WildlyPopular, 30, -38], [$p->ownerCount, $p->wearerCount, $p->oneIn, $p->rank, $p->of, $p->label, $p->trend?->windowDays, $p->trend?->wearerDelta]);
        self::assertSame(['tracked_users', 'clothing-popularity'], [$result->meta()->population?->scope, $result->meta()->method?->name]);

        $colors = $item->colors()->take(5)->get();
        self::assertSame('clothing.colors', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/colors?hotel=nl&limit=5', $this->last());
        self::assertSame([RefKind::Clothing, 7557, [45], ['F6D059'], 0.41], [$colors->furni->kind, $colors->wearerCount, $colors->colorways[0]->colorIds, $colors->colorways[0]->colors, $colors->colorways[0]->share]);

        $wearers = $item->wearers()->sortBy(WearerSort::Random)->take(10)->list();
        self::assertSame('clothing.wearers', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/wearers?hotel=nl&limit=10&sort=random', $this->last());
        self::assertSame(['Example-Ana', ['F6D059'], 'sampled', 6902], [$wearers->first()?->user->name, $wearers->first()?->colors, $wearers->meta()->population?->scope, $wearers->meta()->population?->of]);
    }

    public function test_the_popular_list_and_the_boards(): void
    {
        $nl = $this->nl();

        $popular = $nl->clothing()->popular()->filter(part: 'hr', metric: PopularityMetric::Owners)->page(10);
        self::assertSame('clothing.popular', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/clothing/popular?hotel=nl&limit=10&metric=owners&part=hr', $this->last());
        self::assertSame(['Slordige Haarkuif', 75572, null], [$popular->first()?->furni->name, $popular->first()?->popularity->ownerCount, $popular->first()?->popularity->trend]);

        $board = $nl->leaderboards()->get(Board::BadgeCollectors)->page();
        self::assertSame('insights.leaderboards', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/hotels/nl/insights/leaderboards/badge-collectors', $this->last());
        self::assertSame([1, RefKind::User, 'Example-Ana', 497.0, 'badges'], [$board->first()?->rank, $board->first()?->subject->kind, $board->first()?->subject->name, $board->first()?->value, $board->first()?->valueLabel]);
        self::assertSame('enriched_users', $board->meta()->population?->scope);

        $worn = $nl->leaderboards()->mostWornClothing(part: 'hr')->page();
        self::assertStringEndsWith('/insights/leaderboards/most-worn-clothing?part=hr', $this->last());
        self::assertSame(RefKind::Clothing, $worn->first()?->subject->kind, 'a clothing subject is kind clothing');
    }

    public function test_samples_are_bounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->nl()->clothing()->item('clothing_harajukuhair')->wearers()->take(51);
    }
}
