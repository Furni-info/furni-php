<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Enums\Gender;
use Furni\Furni;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `$client->figures()->sets()` and `->palettes()`: the figure data, fixtures from schema 08. */
final class FigureDataTest extends TestCase
{
    private MockTransport $transport;

    private function client(): \Furni\Client
    {
        $this->transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');

        return Furni::client('test-key', transport: $this->transport);
    }

    public function test_a_page_of_sets_with_its_layers_and_catalogue(): void
    {
        $page = $this->client()->figures()->sets()->page();

        self::assertSame('figures.sets', $this->transport->lastRequest()?->operation);
        self::assertStringEndsWith('/figures/sets', $this->transport->lastRequest()->url, 'no hotel, no default limit sent');
        self::assertCount(3, $page);
        [$hr, $hd, $ch] = $page->toArray();
        self::assertSame(['hr', 3322, Gender::Unisex, 2, true], [$hr->type, $hr->setId, $hr->gender, $hr->paletteId, $hr->colorable]);
        self::assertSame(['ha'], $hr->hiddenLayers);
        self::assertSame([['hr', 3322, 1]], array_map(static fn($p): array => [$p->part, $p->id, $p->colorIndex], $hr->parts));
        self::assertSame(['clothing_gatsby'], array_map(static fn($r): string => $r->id, $hr->catalogue));
        self::assertSame([], $hd->catalogue, 'a default set is granted by no item');
        self::assertSame([true, 2], [$ch->club, $ch->colorSlots]);
        self::assertSame(5120, $page->total);
        self::assertNotNull($page->nextCursor);
    }

    public function test_filters_and_the_empty_answer_for_a_type_the_data_does_not_hold(): void
    {
        $sets = $this->client()->figures()->sets();

        $hair = $sets->filter(type: 'hr', gender: Gender::Female)->page();
        self::assertStringEndsWith('/figures/sets?gender=F&type=hr', (string) $this->transport->lastRequest()?->url);
        self::assertCount(1, $hair);

        $none = $sets->filter(type: 'zz')->page();
        self::assertCount(0, $none);
        self::assertSame('no-match', $none->meta()->availability->reasonCode?->value);
    }

    public function test_a_malformed_type_or_gender_fails_before_a_request(): void
    {
        $sets = $this->client()->figures()->sets();
        $before = $this->transport->sentCount();

        foreach ([['HR', null], ['hr-1', null], [null, 'X']] as [$type, $gender]) {
            try {
                $sets->filter(type: $type, gender: $gender);
                self::fail('refused');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame($before, $this->transport->sentCount());
    }

    public function test_palettes_are_one_bounded_request(): void
    {
        $palettes = $this->client()->figures()->palettes();
        $list = $palettes->list();

        self::assertSame('figures.palettes', $this->transport->lastRequest()?->operation);
        self::assertCount(2, $list);
        self::assertSame([1, 2], array_map(static fn($p): int => $p->id, $list->toArray()));
        $skin = $palettes->get(1);
        self::assertSame(['F5DA88', 1, false], [$skin?->colors[0]->hex, $skin?->colors[0]->index, $skin?->colors[0]->club]);
        self::assertNull($palettes->get(99));
        self::assertTrue($palettes->get(2)?->colors[1]->club);
    }
}
