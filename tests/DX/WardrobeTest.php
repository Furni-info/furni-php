<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\ClothingData;
use Furni\Enums\Gender;
use Furni\Enums\PromoColorMethod;
use Furni\Hotel;

/**
 * A wardrobe page on the clothing family: a hair list on NL with each item's detail, one item's
 * palette and promo colours, and the part-type reference.
 */
final class WardrobeTest extends FansiteTestCase
{
    public function test_hair_list_with_details(): void
    {
        $page = $this->fansite()->hotel(Hotel::NL)->clothing()->filter(part: 'hr')->with(ClothingData::Details)->page(limit: 24);

        $html = '';
        foreach ($page as $entry) {
            $slots = array_map(static fn($p) => "{$p->part}×{$p->colorSlots}", $entry->detail->parts);
            $html .= sprintf('<li>%s (%s) %s</li>', $entry->name, $entry->gender->value, implode(' ', $slots));
        }

        self::assertStringContainsString('<li>Harajuku Haar (U) hr×1</li>', $html);
        self::assertStringContainsString('<li>Vlechten (F) hr×2</li>', $html);
        self::assertSame(Gender::Unisex, $page->first()?->gender, 'U is a valid clothing gender');
        self::assertSame(3, $this->transport->sentCount(), 'the page, then one detail per item');
        $this->assertSent('clothing.index', ['part' => 'hr', 'hotel' => 'nl', 'limit' => '24']);
        $this->assertSent('clothing.show', ['hotel' => 'nl']);
    }

    public function test_palette_and_promo_colours(): void
    {
        $hair = $this->fansite()->hotel(Hotel::NL)->clothing()->get('clothing_harajukuhair');

        self::assertSame([45, 'F6D059'], [$hair->detail->palette->colors[0]->id, $hair->detail->palette->colors[0]->hex]);
        $promo = $hair->detail->promoColors[0];
        self::assertSame([['F6D059'], [45], 0.93, PromoColorMethod::Mask], [$promo->colors, $promo->colorIds, $promo->confidence, $promo->method]);
        self::assertSame([], $hair->detail->hiddenLayers);
        self::assertSame(1, $this->transport->sentCount(), 'Details is the root');
    }

    public function test_part_reference_is_hotel_independent(): void
    {
        $parts = $this->fansite()->hotel(Hotel::NL)->clothing()->parts()->list();

        $base = array_values(array_map(static fn($p) => $p->part, array_filter($parts->toArray(), static fn($p) => $p->basePart)));
        self::assertSame(['hr', 'hd', 'ch'], $base, 'base body parts exist without an item');
        $this->assertNotSentParam('clothing.parts', 'hotel');
    }
}
