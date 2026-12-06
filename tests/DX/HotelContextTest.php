<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Exceptions\HotelContextRequiredException;
use Furni\Hotel;
use InvalidArgumentException;

final class HotelContextTest extends FansiteTestCase
{
    // --- the platform resources ---------------------------------------------------

    public function test_building_queries_does_no_io_and_the_hotel_is_inherited(): void
    {
        $nl = $this->fansite()->hotel('nl');
        $query = $nl->coverage()->filter(dataset: 'shop');

        self::assertSame(Hotel::NL, $nl->hotel);
        self::assertSame(0, $this->transport->sentCount());

        $query->plan();                                                             // inspecting is not I/O either
        self::assertSame(0, $this->transport->sentCount());

        $query->list();
        $this->assertSent('meta.coverage', ['hotel' => 'nl', 'dataset' => 'shop']);
        self::assertSame(1, $this->transport->sentCount());
    }

    public function test_the_canonical_context_sends_no_hotel(): void
    {
        $ledger = $this->fansite()->coverage()->list();

        $this->assertNotSentParam('meta.coverage', 'hotel');
        self::assertCount(3, $ledger);
    }

    public function test_contexts_are_independent_and_immutable(): void
    {
        $client = $this->fansite();
        $de = $client->hotel(Hotel::DE);
        $nl = $client->hotel(Hotel::NL);

        $de->coverage()->filter(dataset: 'shop')->list();
        $nl->coverage()->list();

        $this->assertSent('meta.coverage', ['hotel' => 'de', 'dataset' => 'shop']);
        $this->assertSent('meta.coverage', ['hotel' => 'nl']);
        self::assertSame(Hotel::DE, $de->hotel);
    }

    public function test_all_is_not_a_hotel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("'all' is not a hotel");
        $this->fansite()->hotel('all');
    }

    public function test_codes_are_accepted_in_any_case_and_sent_canonically(): void
    {
        $this->fansite()->hotel('NL')->coverage()->list();

        $this->assertSent('meta.coverage', ['hotel' => 'nl']);
    }

    // --- furni resources ------------------------------------------------

    public function test_hotel_context_reaches_furni_queries(): void
    {

        $nl = $this->fansite()->hotel('nl');
        $query = $nl->furni()->search('troon')->take(5);

        self::assertSame(0, $this->transport->sentCount());

        $query->list();
        $this->assertSent('furni.search', ['q' => 'troon', 'hotel' => 'nl', 'limit' => '5']);
    }

    public function test_hotel_independent_operations_ignore_the_context(): void
    {

        $this->fansite()->hotel(Hotel::DE)->furni()->item('throne')->revisions()->get();

        $this->assertSent('furni.revisions', ['classname' => 'throne']);
        $this->assertNotSentParam('furni.revisions', 'hotel');
    }

    public function test_canonical_context_sends_no_hotel_to_furni(): void
    {

        $this->fansite()->furni()->get('throne');

        $this->assertNotSentParam('furni.show', 'hotel');
    }

    public function test_resolve_needs_a_hotel_context(): void
    {

        self::assertSame('seaside_c26_chest', $this->fansite()->hotel(Hotel::NL)->furni()->resolve(18277)->classname);

        $this->expectException(HotelContextRequiredException::class);
        $this->fansite()->furni()->resolve(18277);
    }
}
