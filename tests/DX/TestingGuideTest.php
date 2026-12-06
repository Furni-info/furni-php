<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Client;
use Furni\Exceptions\TemporarilyUnavailableException;
use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\FakeClock;
use Furni\Testing\FakeSleeper;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

/**
 * The code of docs/guides/08-testing-with-mocktransport.md, executed: how a fansite tests its own
 * pages without the network. `FurniPage` stands in for the application's code.
 */
final class TestingGuideTest extends TestCase
{
    /** Your application's code: it receives the client, it never creates it. */
    private static function furniPage(Client $client, string $classname): string
    {
        try {
            $item = $client->hotel(Hotel::NL)->furni()->find($classname);
        } catch (TemporarilyUnavailableException) {
            return 'Furni.info is resting, try again soon.';
        }

        return $item === null ? 'No such furni.' : "{$item->name} ({$item->classname})";
    }

    public function test_canned_responses_from_fixture_files(): void
    {
        // tests/Fixtures/furni.throne@hotel=nl.json answers GET /v1/furni/throne?hotel=nl.
        $transport = MockTransport::fixtures(__DIR__.'/../Fixtures');
        $client = Furni::client('test-key', transport: $transport);

        self::assertSame('Troon (throne)', self::furniPage($client, 'throne'));
        self::assertSame('No such furni.', self::furniPage($client, 'nope'), 'no fixture: a 404');

        // What was sent, exactly:
        self::assertCount(2, $transport->sent());
        self::assertSame(['hotel' => 'nl'], MockTransport::queryOf($transport->sentFor('furni.show')[0]));
    }

    public function test_scripted_responses_and_errors(): void
    {
        $transport = new MockTransport();
        $transport->push(MockResponse::problem(503, 'temporarily-unavailable', 'Maintenance.'));
        $client = Furni::client('test-key', transport: $transport);

        self::assertSame('Furni.info is resting, try again soon.', self::furniPage($client, 'throne'));
        self::assertSame(1, $transport->sentCount(), 'the default (interactive) profile does not wait out a 503');
    }

    public function test_no_response_at_all(): void
    {
        $transport = new MockTransport();
        $transport->push(MockResponse::noResponse('Connection refused'), MockResponse::noResponse('Connection refused'));
        $clock = new FakeClock();
        $client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));

        try {
            $client->meta()->health()->get();
            self::fail('no response');
        } catch (TransportException $e) {
            self::assertStringContainsString('Connection refused', $e->getMessage());
        }
        self::assertSame(2, $transport->sentCount(), 'the interactive profile retries a connection failure once');
    }

    public function test_a_handler_for_anything_dynamic(): void
    {
        // A saved real response (here: one of this repository's fixtures), served for one path.
        $saved = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/furni.throne@hotel=nl.json'), true);
        $transport = new MockTransport(static fn($request) => str_contains($request->url, '/furni/throne')
            ? MockResponse::json(200, $saved['body'])
            : MockResponse::problem(404, 'not-found', 'Not here.'));
        $client = Furni::client('test-key', transport: $transport);

        self::assertSame('Troon (throne)', self::furniPage($client, 'throne'));
    }

    public function test_time_and_waits_without_sleeping(): void
    {
        // A fake clock and sleeper: retries, cache expiry and budgets run instantly and deterministically.
        $clock = new FakeClock();
        $transport = MockTransport::fixtures(__DIR__.'/../Fixtures');
        $client = Furni::client('test-key', transport: $transport, clock: $clock, sleeper: new FakeSleeper($clock));

        self::furniPage($client, 'throne');
        self::furniPage($client, 'throne');
        self::assertSame(1, $transport->sentCount(), 'the second call is a cache hit');

        $clock->advance(3601); // past max-age
        self::furniPage($client, 'throne');
        self::assertSame(2, $transport->sentCount(), 'revalidated with the stored ETag (a 304)');
    }
}
