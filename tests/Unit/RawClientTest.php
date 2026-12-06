<?php

declare(strict_types=1);

namespace Furni\Tests\Unit;

use DateTimeImmutable;
use Furni\Exceptions\MissingApiKeyException;
use Furni\Exceptions\NotFoundException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RawClientTest extends TestCase
{
    public function test_raw_get_goes_through_the_pipeline(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope(['classname' => 'rare_dragonlamp*3']));
        $client = Furni::client('k', transport: $transport);

        $result = $client->raw()->get('/furni/rare_dragonlamp*3', ['hotel' => Hotel::NL, 'x' => null]);

        $request = $transport->lastRequest();
        self::assertSame('https://api.furni.info/v1/furni/rare_dragonlamp%2A3?hotel=nl', $request?->url);
        self::assertSame('furni.show', $request->operation);
        self::assertSame('Bearer k', $request->headers->get('Authorization'));
        self::assertSame(['classname' => 'rare_dragonlamp*3'], $result->data());
        self::assertTrue($result->meta()->availability->isAvailable());
        self::assertSame(MockResponse::REQUEST_ID, $result->response()->requestId());
    }

    public function test_known_keyless_paths_work_without_a_key(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope(['api' => 'ok']));

        Furni::client(transport: $transport)->raw()->get('/meta/health');

        self::assertFalse($transport->lastRequest()?->headers->has('Authorization'));
    }

    public function test_known_keyed_paths_without_a_key_fail_before_io(): void
    {
        $transport = new MockTransport();

        try {
            Furni::client(transport: $transport)->raw()->get('/furni/throne');
            self::fail('expected MissingApiKeyException');
        } catch (MissingApiKeyException) {
            self::assertSame(0, $transport->sentCount());
        }
    }

    public function test_unknown_paths_send_the_key_only_when_there_is_one(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope([]), MockResponse::envelope([]));

        Furni::client('k', transport: $transport)->raw()->get('/some/future/path');
        $request = $transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('Bearer k', $request->headers->get('Authorization'));
        self::assertNull($request->operation);

        Furni::client(transport: $transport)->raw()->get('/some/future/path');
        self::assertFalse($transport->lastRequest()?->headers->has('Authorization'));
    }

    public function test_query_values_are_canonical(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope([]));

        Furni::client('k', transport: $transport)->raw()->get('/furni', [
            'rare' => true,
            'changed_since' => new DateTimeImmutable('2026-09-17T12:00:00+02:00'),
            'include' => ['a', 'b'],
            'limit' => 5,
        ]);

        self::assertSame('https://api.furni.info/v1/furni?changed_since=2026-09-17T10%3A00%3A00Z&include=a,b&limit=5&rare=true', $transport->lastRequest()?->url);
    }

    public function test_errors_throw_typed_exceptions(): void
    {
        $transport = (new MockTransport())->push(MockResponse::problem(404, 'not-found', 'Furni not found.'));

        $this->expectException(NotFoundException::class);
        Furni::client('k', transport: $transport)->raw()->get('/furni/nope');
    }

    public function test_versioned_paths_are_explained(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('use "/furni/throne", not "/v1/furni/throne"');
        Furni::client('k', transport: new MockTransport())->raw()->get('/v1/furni/throne');
    }

    public function test_paths_must_be_relative_and_query_free(): void
    {
        $raw = Furni::client('k', transport: new MockTransport())->raw();

        try {
            $raw->get('furni/throne');
            self::fail('expected exception');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        $raw->get('/furni/throne?hotel=nl');
    }
}
