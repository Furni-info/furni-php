<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * an item with no published name (unreleased: furnidata only holds the placeholder) has `name`
 * and `name_hotel` null. The SDK keeps them null, never inventing a name from the classname.
 */
final class NullNameTest extends TestCase
{
    /** @return array<array-key, mixed> the fixture's `data` object (or its first row, for a list) */
    private static function row(string $fixture, bool $first = false): array
    {
        $data = self::body($fixture)['data'];
        $row = $first && is_array($data) ? ($data[0] ?? null) : $data;
        self::assertIsArray($row);

        return $row;
    }

    /** @return array<string, mixed> */
    private static function meta(string $fixture): array
    {
        $meta = self::body($fixture)['meta'];
        self::assertIsArray($meta);

        return array_combine(array_map('strval', array_keys($meta)), $meta);
    }

    /** @return array<array-key, mixed> */
    private static function body(string $fixture): array
    {
        $json = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/'.$fixture), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertIsArray($json['body']);

        return $json['body'];
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    private static function unnamed(array $row): array
    {
        return ['name' => null, 'name_hotel' => null] + $row;
    }

    /** @param array<string, mixed> $meta */
    private static function client(mixed $data, array $meta): \Furni\Client
    {
        return Furni::client('test-key', transport: new MockTransport(static fn(Request $r) => MockResponse::envelope($data, $meta)));
    }

    public function test_a_furni_detail_without_a_published_name(): void
    {
        $fixture = 'furni.throne@hotel=nl.json';
        $item = self::client(self::unnamed(self::row($fixture)), self::meta($fixture))->hotel(Hotel::NL)->furni()->get('throne');

        self::assertSame(['throne', null, null], [$item->classname, $item->name, $item->nameHotel]);
        self::assertNull($item->detail->name);
        self::assertNull($item->detail->nameHotel);
    }

    public function test_a_search_hit_without_a_published_name_matches_on_its_classname(): void
    {
        $fixture = 'furni.search@hotel=nl&limit=5&q=troon.json';
        $row = ['matched_name' => 'clothing_nt_merchxmas26'] + self::unnamed(self::row($fixture, first: true));
        $hit = self::client([$row], self::meta($fixture))->hotel(Hotel::NL)->furni()->search('clothing_nt_merchxmas26')->list()->toArray()[0];

        self::assertSame([null, null, 'clothing_nt_merchxmas26'], [$hit->name, $hit->nameHotel, $hit->matchedName]);
    }

    public function test_a_clothing_detail_without_a_published_name(): void
    {
        $fixture = 'clothing.clothing_harajukuhair@hotel=nl.json';
        $item = self::client(self::unnamed(self::row($fixture)), self::meta($fixture))->hotel(Hotel::NL)->clothing()->get('clothing_harajukuhair');

        self::assertSame([null, null], [$item->name, $item->nameHotel]);
    }
}
