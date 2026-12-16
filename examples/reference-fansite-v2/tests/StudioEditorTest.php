<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Furni;
use FurniClubV2\Fixtures\FixtureApi;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** The room editor's server side: the size clamp, the furni facts it asks for, and what it renders. */
final class StudioEditorTest extends TestCase
{
    public function test_the_picture_size_is_one_or_two_and_nothing_else(): void
    {
        self::assertSame(1, studio_room_scale([]));
        self::assertSame(1, studio_room_scale(['scale' => '1']));
        self::assertSame(2, studio_room_scale(['scale' => '2']));
        foreach (['0', '3', '4', '-1', '9999', '2.5', 'x', '1e3'] as $bad) {
            try {
                studio_room_scale(['scale' => $bad]);
                self::fail('scale '.$bad.' must be refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_bad_classname_costs_the_editor_no_request_at_all(): void
    {
        $transport = FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json');
        $client = Furni::client('test-key', appName: 'editor-clamp', transport: $transport);

        foreach (['../etc', '..', ' ', 'a b', str_repeat('a', 101), 'x"><script>', '', '-x', '.hidden'] as $bad) {
            self::assertNull(studio_room_furni_meta($client, $bad, 'https://api.example/v1'), $bad);
            self::assertSame(0, $transport->sentCount(), 'a refused name must not reach the API: '.$bad);
        }
    }

    public function test_the_furni_facts_are_a_fixed_shape_of_named_fields(): void
    {
        $transport = FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json');
        $client = Furni::client('test-key', appName: 'editor-meta', transport: $transport);

        $meta = studio_room_furni_meta($client, 'throne', 'https://api.example/v1');

        self::assertNotNull($meta);
        self::assertSame(['cn', 'w', 'l', 'z', 'stack', 'dirs', 'states', 'still'], array_keys($meta));
        self::assertSame('throne', $meta['cn']);
        self::assertGreaterThanOrEqual(1, $meta['w']);
        self::assertGreaterThanOrEqual(1, $meta['l']);
        self::assertGreaterThanOrEqual(1, $meta['states']);
        self::assertNotSame([], $meta['dirs']);
        foreach ($meta['dirs'] as $d) {
            self::assertStringStartsWith('https://api.example/v1/render/furni/throne', $meta['still'][$d]);
        }
        self::assertLessThanOrEqual(2, $transport->sentCount(), 'the facts and the visual: two calls, nothing more');
    }

    public function test_the_palette_is_plain_classnames_the_editor_may_ask_about(): void
    {
        foreach (array_keys(STUDIO_ROOM_PALETTE) as $cn) {
            self::assertTrue(studio_grid_classname($cn), $cn);
        }
    }

    public function test_the_editor_markup_carries_its_limits_and_a_picture_of_this_room(): void
    {
        $html = studio_room_editor_html(['preset' => 'lounge', 'scale' => '2']);

        self::assertStringContainsString('data-room-editor', $html);
        self::assertStringContainsString('data-max-items="'.STUDIO_ROOM_MAX_ITEMS.'"', $html);
        self::assertStringContainsString('/studio-room-image.php?', $html);
        self::assertStringContainsString('data-act="undo"', $html);
        self::assertStringContainsString('Wall items are edited in the Items box', $html);
        foreach (array_keys(STUDIO_ROOM_PALETTE) as $cn) {
            self::assertStringContainsString('data-add="'.$cn.'"', $html);
        }
    }
}
