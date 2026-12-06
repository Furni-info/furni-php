<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Enums\Gender;
use Furni\Furni;
use Furni\Hotel;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Tests\Support\Fixtures;

/**
 * An outfit tool on the keyless figure utilities: encode chosen clothing, show the parts, decode
 * the figure back.
 */
final class OutfitToolTest extends FansiteTestCase
{
    private static function server(): \Closure
    {
        return static function (Request $request): Response {
            $query = MockTransport::queryOf($request);
            if ($request->operation === 'figures.decode' && str_contains($request->url, '%20')) {
                return MockResponse::problem(400, 'invalid-parameter', 'Unparseable figure string.', ['param' => 'figure']);
            }
            $fixture = Fixtures::json('figures/'.($request->operation === 'figures.encode' ? 'encoded' : 'decoded').(($query['hotel'] ?? null) === 'nl' ? '.nl' : '').'.json');
            /** @var array<string, string> $headers */
            $headers = $fixture['headers'];

            return MockResponse::json(200, $fixture['body'], $headers);
        };
    }

    public function test_outfit_tool(): void
    {
        $furni = $this->fansiteWith(self::server());

        $encoded = $furni->hotel(Hotel::NL)->figures()->encode(
            ['clothing_harajukuhair' => [45], 'shirt_basic'],
            gender: Gender::Male,
        );
        $decoded = $furni->figures()->decode($encoded->figure);

        $html = '';
        foreach ($encoded->parts as $part) {
            $html .= sprintf('<li>%s: %s #%s</li>', $part->partName, $part->furni->name ?? 'base body', implode(' #', $part->colors));
        }

        self::assertSame($decoded->figure, $encoded->figure, 'the contract\'s string-exact round trip');
        self::assertStringContainsString('<li>Hair: Harajuku Haar #F6D059</li>', $html);
        self::assertStringContainsString('<li>Head: base body #FFCB98</li>', $html);
        self::assertSame([], $encoded->unresolved);
        self::assertSame(Gender::Male, $decoded->gender);

        self::assertSame(2, $this->transport->sentCount());
        $this->assertSent('figures.encode', ['items' => 'clothing_harajukuhair:45,shirt_basic', 'gender' => 'M', 'hotel' => 'nl']);
        $this->assertNotSentParam('figures.encode', 'base');
        $this->assertNotSentParam('figures.decode', 'hotel');
        self::assertFalse($this->transport->sentFor('figures.encode')[0]->headers->has('Authorization'), 'keyless, even with a key configured');
    }

    public function test_the_example_script_runs_against_the_same_answers(): void
    {
        $client = Furni::client(transport: new MockTransport(self::server()));

        ob_start();
        (static function () use ($client): void {
            require __DIR__.'/../../examples/outfit-tool.php';
        })();
        $output = (string) ob_get_clean();

        self::assertStringContainsString('Figure: hr-3871-45.hd-180-1.ch-3030-1408.lg-3023-1408', $output);
        self::assertStringContainsString('Hair: Harajuku Haar (clothing_harajukuhair), #F6D059', $output);
        self::assertStringContainsString('Round trip: exact', $output);
        self::assertStringContainsString('Rejected: figure is not a figure string', $output);
    }
}
