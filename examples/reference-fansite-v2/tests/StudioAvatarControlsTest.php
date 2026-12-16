<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use PHPUnit\Framework\TestCase;

/** The avatar studio's controls: chips, the direction wheel, presets and the eight-direction strip. */
final class StudioAvatarControlsTest extends TestCase
{
    private const BASE = 'https://api.example/v1';

    public function test_a_pick_sets_one_option_and_leaves_the_rest(): void
    {
        $next = studio_avatar_pick(['figure' => 'hr-100-61', 'dir' => '2', 'gesture' => 'sml', 'pick' => 'action:wav']);

        self::assertSame(['figure' => 'hr-100-61', 'dir' => '2', 'gesture' => 'sml', 'action' => 'wav'], $next);
        self::assertArrayNotHasKey('pick', $next);
    }

    public function test_the_address_keeps_only_what_differs_from_the_defaults(): void
    {
        self::assertSame(['scale' => '2'], studio_avatar_pick(['scale' => '2', 'anim' => 'webp', 'frame' => '', 'pick' => 'headonly:']));
        self::assertSame([], studio_avatar_pick(['scale' => '1', 'anim' => 'webp']));
    }

    public function test_an_empty_pick_clears_the_option(): void
    {
        self::assertSame(['dir' => '2'], studio_avatar_pick(['dir' => '2', 'gesture' => 'sml', 'pick' => 'gesture:']));
    }

    public function test_a_preset_sets_the_figure_and_only_a_known_preset_does(): void
    {
        $next = studio_avatar_pick(['dir' => '4', 'pick' => 'preset:classic']);
        self::assertSame(STUDIO_FIGURES['classic'][1], $next['figure']);
        self::assertSame('4', $next['dir'], 'turning is kept across a new look');

        self::assertArrayNotHasKey('figure', studio_avatar_pick(['pick' => 'preset:nobody']));
    }

    public function test_a_pick_can_only_set_the_options_the_controls_offer(): void
    {
        foreach (['figure:hr-1', 'scale:4', 'cn:throne', 'pick:dir:1', '../x:1', 'dir:a b', 'dir:'.str_repeat('1', 41)] as $pick) {
            $next = studio_avatar_pick(['dir' => '2', 'pick' => $pick]);
            self::assertSame(['dir' => '2'], $next, $pick);
        }
    }

    public function test_every_preset_is_a_valid_figure_the_builder_accepts(): void
    {
        self::assertGreaterThanOrEqual(5, count(STUDIO_FIGURES));
        $seen = [];
        foreach (STUDIO_FIGURES as [$label, $figure]) {
            self::assertNull(studio_avatar(['figure' => $figure], self::BASE)['error'], $label);
            self::assertNotContains($figure, $seen, 'each look is its own');
            $seen[] = $figure;
            self::assertMatchesRegularExpression('~^[a-z]{2}-\d+-\d+(\.[a-z]{2}-\d+-\d+)+$~', $figure);
        }
    }

    public function test_the_wheel_has_eight_directions_and_marks_the_current_one(): void
    {
        $html = studio_direction_wheel(['dir' => '3'], 'dir', 'Body direction');

        self::assertSame(8, preg_match_all('~name="pick" value="dir:[0-7]"~', $html));
        self::assertStringContainsString('value="dir:3" aria-label="Body direction 3" aria-pressed="true"', $html);
        self::assertSame(1, substr_count($html, 'aria-pressed="true"'), 'only the current one');
        self::assertStringContainsString('value="dir:" aria-pressed="false"', $html, 'a way back to the default');
    }

    public function test_a_chip_that_is_on_clears_when_pressed_again(): void
    {
        $on = studio_chip_group(['gesture' => 'sml'], 'gesture', 'Gesture', STUDIO_GESTURES);
        self::assertStringContainsString('value="gesture:" aria-pressed="true">smile', $on);
        self::assertStringContainsString('value="gesture:sad" aria-pressed="false">sad', $on);
    }

    public function test_the_strip_is_the_same_look_in_all_eight_directions_each_with_its_code(): void
    {
        $strip = studio_avatar_strip(['figure' => STUDIO_FIGURES['hoodie'][1], 'gesture' => 'sml', 'dir' => '5'], self::BASE, '/studio-avatar.php');

        self::assertCount(8, $strip);
        foreach ($strip as $d => $tile) {
            self::assertStringContainsString('direction='.$d, $tile['url']);
            self::assertStringContainsString('->direction('.$d.')', $tile['code']);
            self::assertStringContainsString('gesture=sml', $tile['url'], 'every direction keeps the other options');
            self::assertStringContainsString('dir='.$d, $tile['href']);
            self::assertSame($d === 5, $tile['current']);
        }
    }

    public function test_a_refused_option_gives_no_strip_instead_of_eight_broken_pictures(): void
    {
        self::assertSame([], studio_avatar_strip(['gesture' => 'wink'], self::BASE, '/studio-avatar.php'));
    }
}
