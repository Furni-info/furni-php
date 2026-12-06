<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Query\Furni;

use Furni\Enums\VisualBehaviour;
use Furni\Furni;
use Furni\Http\Request;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * `->furni()->item($cn)->visual()` (06 VisualMeta): ahead of the pinned snapshot's transitions
 * (`from`/`to` nullable), so the bodies here are inline.
 */
final class FurniVisualTest extends TestCase
{
    /** @param array<string, mixed> $data */
    private static function client(array $data, MockTransport &$transport): \Furni\Client
    {
        $transport = new MockTransport(static fn(Request $r) => MockResponse::envelope($data, MockResponse::meta(['freshness' => ['as_of' => '2026-09-17T09:00:00Z', 'as_of_kind' => 'observed', 'cadence_class' => 'batch', 'cadence_s' => 14400, 'next_expected_at' => '2026-09-17T13:00:00Z', 'age_s' => 700], 'provenance' => ['default' => 'fact', 'fields' => ['behaviour' => 'derived', 'semantic_states' => 'derived']]])));

        return Furni::client('test-key', transport: $transport);
    }

    public function test_the_visual_meta_reads_states_semantic_states_and_one_ended_transitions(): void
    {
        $transport = new MockTransport();
        $client = self::client(['classname' => 'rare_dragonlamp', 'revision' => 62710, 'behaviour' => 'toggle', 'directions' => [2, 4], 'has_animation' => true,
            'states' => [['id' => 0, 'animated' => false, 'frames' => 1, 'loop_ticks' => 1, 'delays_ms' => [40]], ['id' => 1, 'animated' => true, 'frames' => 2, 'loop_ticks' => 16, 'delays_ms' => [80, 80]]],
            'semantic_states' => ['idle' => 0, 'active' => 1],
            'transitions' => [['from' => null, 'to' => 1, 'state' => 101], ['from' => 1, 'to' => null, 'state' => 102], ['from' => 0, 'to' => 1, 'state' => 103]],
            'color_variants' => [1, 2, 3], 'sizes' => [32, 64], 'icon' => true, 'tick_ms' => 40], $transport);

        $visual = $client->furni()->item('rare_dragonlamp')->visual(62710)->get()->visual;
        self::assertNotNull($visual);

        self::assertSame(['rare_dragonlamp', 62710, VisualBehaviour::Toggle, [2, 4], true, ['idle' => 0, 'active' => 1], [1, 2, 3], true, 40], [$visual->classname, $visual->revision, $visual->behaviour, $visual->directions, $visual->hasAnimation, $visual->semanticStates, $visual->colorVariants, $visual->icon, $visual->tickMs]);
        self::assertSame([32, 64], $visual->sizes, 'the pixel sizes with art');
        self::assertSame([[1, true, 2, 16, [80, 80]]], array_map(static fn($s): array => [$s->id, $s->animated, $s->frames, $s->loopTicks, $s->delaysMs], array_slice($visual->states, 1)));
        self::assertSame([[null, 1, 101], [1, null, 102], [0, 1, 103]], array_map(static fn($t): array => [$t->from, $t->to, $t->state], $visual->transitions), 'null is "any state"');
        self::assertSame('https://api.furni.info/v1/furni/rare_dragonlamp/visual?rev=62710', $transport->sent()[0]->url);
        self::assertSame('furni.visual', $transport->sent()[0]->operation);
    }

    public function test_directions_null_is_unknown_and_never_an_empty_list(): void
    {
        $transport = new MockTransport();
        $client = self::client(['classname' => 'x', 'revision' => 1, 'behaviour' => 'static', 'directions' => null, 'has_animation' => false, 'states' => [], 'semantic_states' => [], 'sizes' => [64], 'transitions' => [], 'color_variants' => [], 'icon' => false, 'tick_ms' => 40], $transport);

        $visual = $client->furni()->item('x')->visual()->get()->visual;
        self::assertNotNull($visual);

        self::assertNull($visual->directions);
        self::assertSame([], $visual->semanticStates);
        self::assertStringNotContainsString('rev=', $transport->sent()[0]->url);
    }

    public function test_an_item_without_extracted_assets_has_no_visual(): void
    {
        $transport = new MockTransport(static fn(Request $r) => MockResponse::envelope(null, MockResponse::meta(['availability' => ['state' => 'not_collected', 'reason' => 'assets-not-extracted']])));
        $client = Furni::client('test-key', transport: $transport);

        $result = $client->furni()->item('no_assets')->visual()->get();

        self::assertNull($result->visual);
        self::assertSame(\Furni\Enums\AvailabilityReason::AssetsNotExtracted, $result->meta()->availability->reasonCode);
    }
}
