<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query;

use Furni\Enums\Gender;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** `clothing()->withPartSets()` (`include=part_sets`): each row also lists the figure sets the item grants. */
final class ClothingPartSetsTest extends TestCase
{
    public function test_the_sets_are_embedded_in_the_same_request(): void
    {
        $transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');
        $page = Furni::client('test-key', transport: $transport)->hotel(Hotel::NL)->clothing()->filter(part: 'hr')->withPartSets()->page(2);

        self::assertSame(1, $transport->sentCount());
        self::assertStringContainsString('include=part_sets', (string) $transport->lastRequest()?->url);
        [$first, $second] = $page->toArray();
        self::assertSame([['hr', 3871, Gender::Unisex, 1]], array_map(static fn($p): array => [$p->part, $p->setId, $p->gender, $p->colorSlots], $first->summary->partSets ?? []));
        self::assertSame([4001, 4002], array_map(static fn($p): int => $p->setId, $second->summary->partSets ?? []));
    }

    public function test_without_the_include_the_field_is_absent_not_empty(): void
    {
        $transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');
        $page = Furni::client('test-key', transport: $transport)->hotel(Hotel::NL)->clothing()->filter(part: 'hr')->page(24);

        self::assertNull($page->first()?->summary->partSets, 'absent, never []');
        self::assertStringNotContainsString('include', (string) $transport->lastRequest()?->url);
    }

    public function test_part_types_carry_their_default_palette_and_what_a_figure_must_hold(): void
    {
        $transport = MockTransport::fixtures(__DIR__.'/../../Fixtures');
        $parts = Furni::client('test-key', transport: $transport)->clothing()->parts()->list()->toArray();

        self::assertSame(['hr', 1, true, true], [$parts[0]->part, $parts[0]->paletteId, $parts[0]->mandatoryMale, $parts[0]->mandatoryFemale]);
        $hat = $parts[3];
        self::assertSame(['ha', false, false], [$hat->part, $hat->mandatoryMale, $hat->mandatoryFemale]);
    }
}
