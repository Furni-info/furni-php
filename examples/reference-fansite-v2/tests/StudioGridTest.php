<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use Furni\Data\Furni\VisualMeta;
use Furni\Data\Furni\VisualState;
use Furni\Enums\VisualBehaviour;
use Furni\Furni;
use Furni\Render\Render;
use FurniClubV2\Fixtures\FixtureApi;
use PHPUnit\Framework\TestCase;

/** The furni studio's grid: every variant the render route can make, each with the code that builds it. */
final class StudioGridTest extends TestCase
{
    private const BASE = 'https://api.example/v1';

    /**
     * @param list<int>|null $directions
     * @param list<VisualState> $states
     * @param list<int> $sizes
     */
    private function visual(?array $directions, array $states, array $sizes = [32, 64], bool $icon = true): VisualMeta
    {
        return new VisualMeta('sample', 1, VisualBehaviour::Static, $directions, false, $states, ['idle' => 0, 'active' => 1], [], [], $sizes, $icon, 40, []);
    }

    /**
     * @param list<array{label: string, url: string, still: ?string, code: string, animated: bool}> $tiles
     *
     * @return array{label: string, url: string, still: ?string, code: string, animated: bool}
     */
    private function tile(array $tiles, string $label): array
    {
        foreach ($tiles as $tile) {
            if ($tile['label'] === $label) {
                return $tile;
            }
        }
        self::fail('no tile '.$label);
    }

    private function state(int $id, bool $animated): VisualState
    {
        return new VisualState($id, $animated, $animated ? 12 : 1, 24, [80]);
    }

    public function test_the_grid_is_every_direction_times_every_state_then_shadow_sizes_and_icon(): void
    {
        $grid = studio_furni_grid('sample', $this->visual([0, 2, 4, 6], [$this->state(0, false), $this->state(1, true)]), self::BASE);

        self::assertNull($grid['error']);
        self::assertSame(4 * 2 + 1 + 2 + 1, $grid['total']);
        self::assertSame($grid['total'], $grid['shown']);
        $labels = array_column($grid['tiles'], 'label');
        self::assertContains('Direction 2 · Active', $labels);
        self::assertContains('No shadow', $labels);
        self::assertContains('Art size 32', $labels);
        self::assertContains('Icon', $labels);
        $active = $this->tile($grid['tiles'], 'Direction 0 · Active');
        self::assertTrue($active['animated']);
        self::assertStringContainsString('.gif?', $active['url']);
        self::assertStringContainsString('.webp?', (string) $active['still'], 'an animated tile has a still for reduced motion');
        $idle = $this->tile($grid['tiles'], 'Direction 0 · Idle');
        self::assertFalse($idle['animated']);
        self::assertNull($idle['still']);
    }

    public function test_every_tiles_code_builds_exactly_its_address(): void
    {
        $grid = studio_furni_grid('sample', $this->visual([0, 2], [$this->state(0, false), $this->state(1, true)]), self::BASE);

        foreach ($grid['tiles'] as $tile) {
            $php = str_replace('$client->render()', '\\'.Render::class.'::at(\''.self::BASE.'\')', $tile['code']);
            $built = eval('use Furni\\Render\\RenderFormat; return '.preg_replace('~^\$url = ~', '', $php));
            self::assertSame($tile['url'], $built, $tile['label']);
        }
    }

    public function test_the_page_asks_for_at_most_the_cap_and_says_how_many_there_are(): void
    {
        $many = $this->visual(range(0, 7), [$this->state(0, false), $this->state(1, true), $this->state(2, false)]);
        $grid = studio_furni_grid('sample', $many, self::BASE);

        self::assertSame(STUDIO_GRID_MAX, $grid['shown']);
        self::assertCount(STUDIO_GRID_MAX, $grid['tiles']);
        self::assertSame(8 * 3 + 1 + 2 + 1, $grid['total']);
        $html = studio_furni_grid_html($grid, 'sample');
        self::assertStringContainsString('Showing '.STUDIO_GRID_MAX.' of 28 variants', $html);
        self::assertSame(STUDIO_GRID_MAX, substr_count($html, 'loading="lazy"'), 'every tile is lazy');
        self::assertSame(STUDIO_GRID_MAX, substr_count($html, 'data-copy'));
    }

    public function test_an_item_with_no_metadata_still_gets_its_default_picture(): void
    {
        $grid = studio_furni_grid('sample', null, self::BASE);

        self::assertSame(2, $grid['total'], 'the default and the shadowless one');
        self::assertSame('Default', $grid['tiles'][0]['label']);
        self::assertStringNotContainsString('->direction(', $grid['tiles'][0]['code'], 'no direction is guessed');
    }

    public function test_a_hostile_classname_makes_no_tiles(): void
    {
        foreach (['../etc', '..', '.', 'a b', str_repeat('a', 101), 'x"><script>', ''] as $bad) {
            $grid = studio_furni_grid($bad, $this->visual([0], [$this->state(0, false)]), self::BASE);
            self::assertSame([], $grid['tiles'], $bad);
            self::assertNotNull($grid['error']);
            self::assertStringNotContainsString('<img', studio_furni_grid_html($grid, $bad));
        }
    }

    public function test_a_bad_classname_costs_no_request_at_all(): void
    {
        $transport = FixtureApi::transport(dirname(__DIR__).'/fixtures/dataset.json');
        $client = Furni::client('test-key', appName: 'clamp-test', transport: $transport);

        foreach (['../etc', '..', '.', ' ', 'a b', str_repeat('a', 101), 'x"><script>', '', '-x', '.hidden'] as $bad) {
            self::assertNull(studio_furni_visual($bad, $client), $bad);
            self::assertSame(0, $transport->sentCount(), 'a refused name must not reach the API: '.$bad);
        }
        self::assertNotNull(studio_furni_visual('throne', $client), 'a good name does');
        self::assertSame(1, $transport->sentCount());
    }
}
