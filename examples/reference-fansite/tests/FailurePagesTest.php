<?php

declare(strict_types=1);

namespace FurniClub\Tests;

use Furni\Exceptions\ConfigurationException;
use Furni\Exceptions\TransportException;
use Furni\Http\Request;
use Furni\Http\Response;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use FurniClub\Failure;
use FurniClub\NotConfigured;
use PHPUnit\Framework\TestCase;

/**
 * Missing, unavailable, misconfigured and empty are different answers, and the pages say so. A live
 * failure is never answered with sample data, and no page ever shows a credential.
 */
final class FailurePagesTest extends TestCase
{
    public function test_a_missing_item_is_a_404_after_exactly_one_request(): void
    {
        $site = new LiveSite(static fn(): Response => MockResponse::problem(404, 'not-found', 'No such furni.'));

        $response = $site->get('/furni/no_such_item?hotel=nl');

        self::assertSame(404, $response->status);
        self::assertStringContainsString('We couldn’t find that furni', $response->body);
        self::assertCount(1, $site->sent(), 'a misspelt classname costs one request: no relations are fetched');
    }

    public function test_an_outage_is_a_503_that_does_not_claim_the_item_is_missing(): void
    {
        $site = new LiveSite(static fn(): Response => MockResponse::problem(503, 'temporarily-unavailable', 'Maintenance.', headers: ['Retry-After' => '30']));

        $response = $site->get('/furni/throne?hotel=nl');

        self::assertSame(503, $response->status);
        self::assertSame('30', $response->headers['Retry-After'] ?? null);
        self::assertStringContainsString('Furni.info can’t be reached right now', $response->body);
        self::assertStringNotContainsString('couldn’t find', $response->body);
    }

    public function test_no_response_at_all_is_unavailable_and_never_falls_back_to_sample_data(): void
    {
        $site = new LiveSite(static fn(Request $r): Response => throw new TransportException('Connection refused.', $r));

        $response = $site->get('/bundles/sample_picnic_room?hotel=nl');

        self::assertSame(503, $response->status);
        self::assertStringNotContainsString('Picnic', $response->body, 'fixture data must never stand in for a live failure');
        self::assertStringNotContainsString('Preview mode', $response->body);
    }

    public function test_a_rejected_key_is_reported_as_a_setup_problem_without_showing_any_credential(): void
    {
        $site = new LiveSite(static fn(): Response => MockResponse::problem(401, 'unauthorized', 'Invalid API key.'));

        $response = $site->get('/?hotel=nl');

        self::assertStringContainsString('This site isn’t connected to Furni.info', $response->body);
        self::assertStringNotContainsString(LiveSite::KEY, $response->body);
        self::assertStringNotContainsString('cf-secret-also-hidden', $response->body);
    }

    public function test_a_homepage_section_failure_leaves_the_other_sections_standing(): void
    {
        $site = new LiveSite(static function (Request $r): Response {
            $path = (string) parse_url($r->url, PHP_URL_PATH);
            if (str_ends_with($path, '/furni/upcoming')) {
                return MockResponse::problem(503, 'temporarily-unavailable');
            }
            if (str_ends_with($path, '/bundles')) {
                return MockResponse::envelope([], MockResponse::meta(['hotel' => 'nl', 'page' => ['count' => 0, 'limit' => 5, 'next_cursor' => null, 'total' => 0]]));
            }

            return MockResponse::problem(404, 'not-found');
        });

        $response = $site->get('/?hotel=nl');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Furni.info can’t be reached right now', $response->body, 'the upcoming section says it failed');
        self::assertStringContainsString('No bundles to show right now.', $response->body, 'the bundle section is empty, which is different');
        $paths = array_column($site->sent(), 'path');
        sort($paths);
        // No featured bundle configured: the newest in-shop bundle is looked for, alongside the
        // newest bundles. There is none, so no bundle lookup follows.
        self::assertSame(['/bundles', '/bundles', '/furni/upcoming'], $paths);
    }

    public function test_an_unread_crafting_table_says_not_read_yet_rather_than_crafts_nothing(): void
    {
        $site = new LiveSite(static function (Request $r): Response {
            $meta = MockResponse::meta(['hotel' => 'nl', 'page' => ['count' => 0, 'limit' => 200, 'next_cursor' => null, 'total' => 0]]);
            if (str_contains((string) parse_url($r->url, PHP_URL_PATH), '/recipes/tables/')) {
                $meta['availability'] = ['state' => 'known_empty', 'reason' => 'recipes-not-read'];

                return MockResponse::envelope(['table' => ['kind' => 'furni', 'id' => 'new_table', 'name' => 'New Table'], 'recipe_count' => 0, 'recipes' => []], $meta);
            }

            return MockResponse::envelope([], $meta);
        });

        $html = $site->get('/crafting/tables/new_table?hotel=nl')->body;

        self::assertStringContainsString('Not read yet', $html);
        self::assertStringNotContainsString('This table has no recipes', $html);
    }

    /** @return iterable<string, array{\Throwable, string}> */
    public static function failures(): iterable
    {
        $request = new Request('GET', 'https://api.furni.info/v1/furni');
        yield 'incomplete configuration' => [new NotConfigured(['Live mode needs an API key.']), 'setup'];
        yield 'SDK configuration' => [new ConfigurationException('bad appName'), 'setup'];
        yield 'no response' => [new TransportException('timeout', $request), 'unavailable'];
        yield 'a bug in the site' => [new \TypeError('oops'), 'internal'];
    }

    /** @dataProvider failures */
    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function test_failures_are_classified_by_what_the_visitor_can_do(\Throwable $e, string $kind): void
    {
        self::assertSame($kind, Failure::of($e)->kind);
    }

    public function test_api_problems_map_to_distinct_kinds(): void
    {
        $kinds = [];
        foreach (['not-found' => 404, 'rate-limit-exceeded' => 429, 'invalid-parameter' => 400, 'temporarily-unavailable' => 503] as $slug => $status) {
            $client = \Furni\Furni::client('k', transport: new MockTransport(static fn(): Response => MockResponse::problem($status, $slug)), profile: \Furni\Profile::interactive()->with(name: 't', transportRetries: 0, rateLimitRetries: 0, unavailableRetries: 0));
            try {
                $client->furni()->get('x');
                self::fail('expected an exception');
            } catch (\Furni\Exceptions\FurniException $e) {
                $kinds[$slug] = Failure::of($e)->kind;
            }
        }

        self::assertSame(['not-found' => 'missing', 'rate-limit-exceeded' => 'busy', 'invalid-parameter' => 'bad-request', 'temporarily-unavailable' => 'unavailable'], $kinds);
    }
}
