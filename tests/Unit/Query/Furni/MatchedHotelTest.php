<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Data\Users\OutfitValuation;
use Furni\Enums\AvailabilityReason;
use Furni\Enums\OutfitTotalReason;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Hydration\Reader;
use Furni\Meta\Ref;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/** The fields the live release added: `matched_hotel`, `total_reason`, a badge ref's `image`, `not-marketplace-traded`. */
final class MatchedHotelTest extends TestCase
{
    /** @return array<array-key, mixed> */
    private static function fixture(string $name): array
    {
        $json = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/'.$name), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        return $json;
    }

    public function test_a_furni_search_match_names_the_hotel_whose_name_matched(): void
    {
        $fixture = self::fixture('furni.search@hotel=com&q=angel.json');
        $body = $fixture['body'];
        self::assertIsArray($body);
        $data = $body['data'];
        $meta = $body['meta'];
        self::assertIsArray($data);
        self::assertIsArray($meta);
        $data[1] = ['matched_hotel' => 'de'] + (array) $data[1];
        $data[0] = ['matched_hotel' => null] + (array) $data[0];
        /** @var array<string, mixed> $meta */
        $client = Furni::client('k', transport: new MockTransport(static fn(Request $r) => MockResponse::envelope($data, $meta)));

        [$home, $other] = $client->hotel(Hotel::COM)->furni()->search('angel')->list()->toArray();

        self::assertNull($home->matchedHotel, 'the classname matched');
        self::assertSame(Hotel::DE, $other->matchedHotel, 'matched on the German name');
    }

    public function test_an_outfit_total_says_why_it_is_null(): void
    {
        $valuation = ['hotel' => 'nl', 'total' => null, 'priced_parts' => 0, 'unpriced_parts' => 3, 'as_of' => '2026-09-17T10:11:00Z'];

        self::assertSame(OutfitTotalReason::NoCurrentPrices, OutfitValuation::fromReader(Reader::of($valuation + ['total_reason' => 'no-current-prices']))->totalReason);
        self::assertSame(OutfitTotalReason::NoTradeableParts, OutfitValuation::fromReader(Reader::of($valuation + ['total_reason' => 'no-tradeable-parts']))->totalReason);
        self::assertNull(OutfitValuation::fromReader(Reader::of(['total' => 12, 'total_reason' => null] + $valuation))->totalReason);
        self::assertSame(OutfitTotalReason::Unrecognized, OutfitValuation::fromReader(Reader::of($valuation + ['total_reason' => 'a-newer-reason']))->totalReason);
    }

    public function test_a_badge_ref_carries_its_art_state_and_other_refs_do_not(): void
    {
        $badge = Ref::fromReader(Reader::of(['kind' => 'badge', 'id' => 'NL0FC', 'name' => 'Fansite Crew', 'image' => ['state' => 'missing', 'format' => null]]));
        $png = Ref::fromReader(Reader::of(['kind' => 'badge', 'id' => 'X', 'name' => null, 'image' => ['state' => 'available', 'format' => 'png']]));
        $furni = Ref::fromReader(Reader::of(['kind' => 'furni', 'id' => 'throne', 'hotel' => 'nl', 'name' => 'Troon']));

        self::assertSame(['missing', null], [$badge->image?->state->value, $badge->image?->format]);
        self::assertSame('png', $png->image?->format?->value);
        self::assertNull($furni->image);
    }

    public function test_nft_items_have_their_own_availability_reason(): void
    {
        self::assertSame(AvailabilityReason::NotMarketplaceTraded, AvailabilityReason::fromWire('not-marketplace-traded'));
        self::assertTrue(AvailabilityReason::NotMarketplaceTraded->isRecognized());
    }
}
