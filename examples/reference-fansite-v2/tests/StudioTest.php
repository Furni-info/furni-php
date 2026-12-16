<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Furni;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/** The Render studio: options in, an SDK-built URL and its PHP out, and a sentence for anything refused. */
final class StudioTest extends TestCase
{
    private const BASE = 'https://api.example/v1';

    public function test_an_avatar_url_and_its_code_come_from_the_same_options(): void
    {
        $studio = studio_avatar(['figure' => 'hr-100-61.hd-180-1', 'gesture' => 'sml', 'dir' => '2', 'action' => 'wav,sig=2', 'effect' => 'dance.1', 'headonly' => '1', 'scale' => '2'], self::BASE);

        self::assertNull($studio['error']);
        self::assertSame('https://api.example/v1/render/avatar/hr-100-61.hd-180-1@2x.webp?action=wav,sig%3D2&direction=2&effect=dance.1&gesture=sml&headonly=1', $studio['url']);
        self::assertFalse($studio['animated'], 'a still unless an animation is asked for');
        foreach (['->direction(2)', '->gesture(Gesture::Smile)', '->action(Action::WAVE, Action::sign(2))', '->effect(\'dance.1\')', '->headOnly()', '->scale(2)'] as $call) {
            self::assertStringContainsString($call, $studio['code']);
        }
        self::assertStringNotContainsString('format(', $studio['code'], 'the default webp needs no format call');
    }

    public function test_an_animation_is_explicit_and_has_a_still_for_reduced_motion(): void
    {
        $studio = studio_avatar(['anim' => 'apng', 'effect' => 'dance.1'], self::BASE);

        self::assertTrue($studio['animated']);
        self::assertStringContainsString('.apng?', (string) $studio['url']);
        self::assertStringContainsString('.webp?', (string) $studio['still']);
        self::assertStringContainsString('->format(RenderFormat::Apng)', $studio['code']);
        $html = studio_picture($studio, 'x');
        self::assertStringContainsString('<source media="(prefers-reduced-motion: reduce)"', $html);
        self::assertStringContainsString('webp', (string) $studio['still']);

        $gif = studio_furni(['cn' => 'throne', 'anim' => 'gif', 'alpha' => 'dither'], self::BASE);
        self::assertStringContainsString('.gif?gifalpha=dither', (string) $gif['url']);
        self::assertStringNotContainsString('<picture>', studio_picture(studio_furni(['cn' => 'throne'], self::BASE), 'x'), 'a still needs no alternative');
    }

    public function test_what_the_server_would_refuse_is_a_sentence_never_a_broken_image(): void
    {
        foreach ([[['dir' => '9'], 'The body direction is a whole number from 0 to 7.'], [['gesture' => 'wink'], 'A gesture is one of sml'], [['action' => 'fly'], 'An action is one of std, wlk, sit, lay, dance, wav, respect'], [['feet' => '99'], 'The feet is a whole number from 0 to 40.'], [['effect' => 'a b'], 'An effect is an id or a name'], [['figure' => 'hr 100/61'], 'letters, digits, dots and dashes'], [['anim' => 'mp4'], 'An image is a still webp'], [['scale' => '0'], 'The size is a whole number from 1 to 4.']] as [$options, $says]) {
            $studio = studio_avatar($options, self::BASE);
            self::assertNull($studio['url'], (string) json_encode($options));
            self::assertStringContainsString($says, (string) $studio['error']);
            self::assertStringNotContainsString('<img', studio_picture($studio, 'x'));
        }
        self::assertNull(studio_furni(['cn' => '../etc'], self::BASE)['url']);
        self::assertNull(studio_furni(['cn' => 'throne', 'state' => 'a b'], self::BASE)['url']);
    }

    public function test_no_key_and_no_name_is_ever_in_a_studio_url(): void
    {
        foreach ([studio_avatar(['figure' => 'hr-100-61'], self::BASE), studio_furni(['cn' => 'throne', 'state' => 'active'], self::BASE)] as $studio) {
            self::assertDoesNotMatchRegularExpression('~key|bearer|token|hotel=|name=~i', (string) $studio['url']);
        }
    }

    public function test_a_room_spec_comes_from_the_form_with_the_code_that_builds_it(): void
    {
        $room = studio_room([]);

        self::assertNull($room['error']);
        self::assertNotNull($room['spec']);
        self::assertStringStartsWith('$spec = RoomSpec::plan([\'xxxxxxxxxx\'', $room['code']);
        self::assertStringContainsString('->withDoor(0, 3)', $room['code']);
        self::assertStringContainsString('->withDecor(floor: \'110\', wallpaper: \'110\', landscape: \'6.8\')', $room['code']);
        self::assertSame(1, substr_count($room['code'], '->withItem(new FloorItem(\'mafia_c26_sofa_white\''));
        self::assertSame(2, substr_count($room['code'], '->withWallItem(new WallItem(\'window_basic\', \':w='));
        $json = json_decode((string) $room['json'], true);
        self::assertIsArray($json);
        self::assertIsArray($json['items']);
        self::assertCount(3, $json['items']);
        self::assertSame(['x' => 0, 'y' => 3], $json['door']);

        $custom = studio_room(['preset' => 'empty', 'plan' => "xxx\nx0x\nxxx", 'items' => "throne 1 1 2 active\nchair 1 1", 'hidewalls' => '1', 'wallh' => '2.5']);
        self::assertNull($custom['error']);
        self::assertStringContainsString('->withWalls(hidden: true)', $custom['code']);
        self::assertStringContainsString('->withWallHeight(2.5)', $custom['code']);
        self::assertStringContainsString('dir: 2, state: \'active\'', $custom['code']);
    }

    public function test_a_room_the_demo_or_the_contract_refuses_is_a_sentence(): void
    {
        $cases = [
            [['plan' => ''], 'The plan is 1 to 24 rows'],
            [['plan' => str_repeat("x0\n", 25)], 'The plan is 1 to 24 rows'],
            [['plan' => "xx\nq!"], 'A plan row is x (no tile)'],
            [['door' => 'one,two'], 'The door is a tile, as x,y'],
            [['floor' => '1 1'], 'A floor or wallpaper is an official id'],
            [['land' => '3'], 'A landscape is a sky and a scene, as sky.scene'],
            [['land' => '3.4.5'], 'A landscape is a sky and a scene'],
            [['land' => 'a.b'], 'A landscape is a sky and a scene'],
            [['wallh' => 'tall'], 'The wall height is a number'],
            [['items' => 'throne 1'], 'An item line is: classname x y'],
            [['items' => implode("\n", array_fill(0, 21, 'throne 1 1'))], 'Up to 20 items here.'],
        ];
        foreach ($cases as [$options, $says]) {
            $room = studio_room($options);
            self::assertNull($room['spec'], (string) json_encode($options));
            self::assertStringContainsString($says, (string) $room['error']);
        }
    }

    public function test_the_sample_room_placeholder_draws_the_tiles_and_the_items(): void
    {
        $room = studio_room([]);
        $svg = studio_room_placeholder($room['rows'], $room['items']);

        self::assertSame(49, substr_count($svg, 'fill="#3a4a6b"'), 'the lounge: 8 x 6 tiles and the door tile');
        self::assertSame(3, substr_count($svg, '<circle'), 'floor items only: a wall item has no tile');
        self::assertStringContainsString('sample: the real renderer draws the room', $svg);
    }

    public function test_a_room_is_drawn_by_posting_its_spec_keyless_and_storing_nothing(): void
    {
        $transport = new \Furni\Testing\MockTransport(\Furni\Testing\RenderFixtures::answer(...));
        $client = \Furni\Furni::client('sk_never_sent', transport: $transport);
        $room = studio_room([]);
        self::assertNotNull($room['spec']);

        $image = studio_room_fetch($client, $room['spec']);

        self::assertStringStartsWith('image/', (string) $image->contentType);
        $sent = $transport->lastRequest();
        self::assertNotNull($sent);
        self::assertSame('POST', $sent->method);
        self::assertStringContainsString('/render/room', $sent->url);
        self::assertSame($room['spec']->toJson(), $sent->body);
        self::assertNull($sent->headers->get('Authorization'), 'a render is keyless: the key is never offered');
        self::assertStringNotContainsString('sk_never_sent', $sent->url);
    }

    public function test_the_landscape_choices_come_from_the_catalogue_with_each_scenes_own_sky(): void
    {
        $transport = FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json');
        $choices = studio_landscape_choices(Furni::client('test-key', appName: 'decor-test', transport: $transport));

        self::assertSame('None', $choices['']);
        self::assertSame('Default sky', $choices['0.0']);
        self::assertSame('Scene 4', $choices['3.4'], 'sky.scene, the scene with the sky the content pairs it with');
        self::assertSame('Scene 8', $choices['6.8']);
        self::assertCount(14, $choices);
        foreach (STUDIO_ROOMS as $key => $preset) {
            self::assertTrue($preset['land'] === '' || isset($choices[$preset['land']]), $key.': a preset’s landscape is one the catalogue lists');
        }
    }

    public function test_every_preset_room_is_valid_has_its_door_on_the_edge_and_its_own_decor(): void
    {
        $decor = [];
        foreach (STUDIO_ROOMS as $key => $preset) {
            $room = studio_room(['preset' => $key]);
            self::assertNull($room['error'], $key);
            self::assertNotNull($room['spec'], $key);
            [$x, $y] = array_map('intval', explode(',', $preset['door']));
            $rows = explode("\n", $preset['plan']);
            self::assertNotSame('x', strtolower($rows[$y][$x]), $key.': the door is a real tile');
            self::assertTrue($x === 0 || $y === 0, $key.': the door is on the room’s edge, not inside it');
            $decor[] = $preset['floor'].'/'.$preset['wall'];
        }
        self::assertCount(count(STUDIO_ROOMS), array_unique($decor), 'each room has its own floor and wallpaper');
    }

    public function test_a_wall_item_line_is_a_placement_and_a_bad_one_is_a_sentence(): void
    {
        $room = studio_room(['preset' => 'empty', 'items' => "window_basic :w=4,0 l=10,12 r active\nthrone 1 1"]);
        self::assertNull($room['error']);
        self::assertStringContainsString("->withWallItem(new WallItem('window_basic', ':w=4,0 l=10,12 r', state: 'active'))", $room['code']);
        $json = json_decode((string) $room['json'], true);
        self::assertIsArray($json);
        self::assertIsArray($json['wallItems'] ?? null);
        self::assertCount(1, $json['wallItems']);

        foreach (['window_basic :w=4,0', 'window_basic :w=4,0 l=10 r', 'window_basic w=4,0 l=10,12 r', 'window_basic :w=400,0 l=10,12 r', 'window_basic :w=4,0 l=10,12 r active extra!'] as $bad) {
            $refused = studio_room(['preset' => 'empty', 'items' => $bad]);
            self::assertNull($refused['spec'], $bad);
            self::assertStringContainsString('An item line is:', (string) $refused['error']);
        }
    }

    public function test_floor_and_wall_items_share_one_cap(): void
    {
        $lines = implode("\n", array_merge(array_fill(0, STUDIO_ROOM_MAX_ITEMS, 'throne 1 1'), ['window_basic :w=4,0 l=10,12 r']));
        $room = studio_room(['preset' => 'empty', 'items' => $lines]);
        self::assertNull($room['spec']);
        self::assertStringContainsString('Up to '.STUDIO_ROOM_MAX_ITEMS.' items', (string) $room['error']);
    }
}
