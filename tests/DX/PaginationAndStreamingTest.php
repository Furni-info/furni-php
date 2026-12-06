<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Enums\ChangelogKind;
use Furni\Hotel;
use Furni\Tests\Support\SyntheticCatalogue;
use Furni\Tests\Support\SyntheticChangelog;

/**
 * Freezes the pagination grammar: `page()` is one request, `stream()` is lazy,
 * `take(n)->list()` is bounded and derives page sizes, `first()` is `limit=1`, unbounded queries
 * offer no `list()`, and cursors replay the identical query.
 *
 * Runs on the changelog (`meta()->changelog()`, page cap 200), served by a synthetic
 * contract-shaped changelog. The furni specs below freeze the same grammar on the catalogue (page
 * cap 500), served by a synthetic contract-shaped catalogue.
 */
final class PaginationAndStreamingTest extends FansiteTestCase
{
    // ---- the changelog ----

    public function test_unbounded_changelog_offers_no_list(): void
    {
        $changelog = $this->fansiteWith(new SyntheticChangelog(SyntheticChangelog::entries(10)))->meta()->changelog();

        self::assertFalse(self::offers($changelog, 'list'));                    // page(), stream(), take() instead
        self::assertTrue(self::offers($changelog->take(10), 'list'));
        self::assertSame(0, $this->transport->sentCount());
    }

    public function test_changelog_page_is_one_request_and_stream_is_lazy(): void
    {
        $query = $this->fansiteWith(new SyntheticChangelog(SyntheticChangelog::entries(500)))->meta()->changelog()->filter(kind: ChangelogKind::Deprecated);

        $page = $query->page(limit: 20);
        self::assertSame(1, $this->transport->sentCount());
        self::assertCount(20, $page);

        $stream = $query->stream();
        self::assertSame(1, $this->transport->sentCount());                      // nothing until iterated
        foreach ($stream as $entry) {
            break;
        }
        self::assertSame(2, $this->transport->sentCount());
        $this->assertSent('meta.changelog', ['kind' => 'deprecated', 'limit' => '200']);  // max page size
    }

    public function test_changelog_take_derives_page_sizes_and_stops(): void
    {
        $this->fansiteWith(new SyntheticChangelog(SyntheticChangelog::entries(1000)))->meta()->changelog()->take(250)->list();

        self::assertSame(['200', '50'], $this->sentQueryValues('meta.changelog', 'limit'));
    }

    public function test_changelog_first_is_limit_one(): void
    {
        $latest = $this->fansiteWith(new SyntheticChangelog(SyntheticChangelog::entries(10)))->meta()->changelog()->first();

        self::assertSame('/synthetic/0', $latest?->path);
        self::assertSame(['1'], $this->sentQueryValues('meta.changelog', 'limit'));
    }

    public function test_changelog_cursor_is_replayed_with_the_identical_query(): void
    {
        $query = $this->fansiteWith(new SyntheticChangelog(SyntheticChangelog::entries(100)))->meta()->changelog()->filter(kind: 'added', path: '/synthetic');
        $first = $query->page(limit: 2);
        $query->page(limit: 2, cursor: $first->nextCursor);

        self::assertSame(
            $this->sentQueryString(0, without: ['cursor']),
            $this->sentQueryString(1, without: ['cursor']),
        );
    }

    // ---- the same grammar on the furni catalogue ----

    public function test_unbounded_collections_offer_no_list(): void
    {

        $catalogue = $this->fansite()->furni();

        self::assertFalse(method_exists($catalogue, 'list'));                       // page(), stream(), take() instead
        self::assertTrue(method_exists($catalogue->take(10), 'list'));
    }

    public function test_page_is_one_request_and_stream_is_lazy(): void
    {

        $query = $this->fansiteWith(new SyntheticCatalogue(2000))->hotel(Hotel::NL)->furni()->filter(rare: true);

        $stream = $query->stream();
        self::assertSame(0, $this->transport->sentCount());                         // nothing until iterated

        foreach ($stream as $entry) {
            break;
        }
        self::assertSame(1, $this->transport->sentCount());
        $this->assertSent('furni.index', ['rare' => 'true', 'hotel' => 'nl', 'limit' => '500']);  // max page size
    }

    public function test_take_derives_page_sizes_and_stops(): void
    {

        $this->fansiteWith(new SyntheticCatalogue(1000))->furni()->take(700)->list();

        self::assertSame(['500', '200'], $this->sentQueryValues('furni.index', 'limit'));
    }

    public function test_cursor_is_replayed_with_the_identical_query(): void
    {

        $query = $this->fansiteWith(new SyntheticCatalogue(100))->furni()->filter(rare: true, type: 'floor');
        $first = $query->page(limit: 2);
        $query->page(limit: 2, cursor: $first->nextCursor);

        self::assertSame(
            $this->sentQueryString(0, without: ['cursor']),
            $this->sentQueryString(1, without: ['cursor']),
        );
    }

    /** Whether autocomplete would offer the method (public API surface). */
    private static function offers(object $subject, string $method): bool
    {
        $class = new \ReflectionClass($subject);

        return $class->hasMethod($method) && $class->getMethod($method)->isPublic();
    }
}
