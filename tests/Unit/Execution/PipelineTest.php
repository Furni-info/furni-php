<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Execution;

use Furni\Exceptions\MissingApiKeyException;
use Furni\Furni;
use Furni\Hotel;
use Furni\Testing\MockResponse;
use Furni\Testing\MockTransport;
use Furni\Version;
use PHPUnit\Framework\TestCase;

final class PipelineTest extends TestCase
{
    public function test_keyed_operations_carry_the_bearer_key(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope([]));
        $client = Furni::client('v4.local.key', transport: $transport);

        $client->runtime()->call('furni.show', ['cn' => 'throne'], ['hotel' => Hotel::NL]);

        $request = $transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('Bearer v4.local.key', $request->headers->get('Authorization'));
        self::assertSame('https://api.furni.info/v1/furni/throne?hotel=nl', $request->url);
        self::assertSame('furni.show', $request->operation);
    }

    public function test_keyless_operations_never_send_the_key(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope(['api' => 'ok']));
        $client = Furni::client('v4.local.key', transport: $transport);

        $client->runtime()->call('meta.health');

        self::assertFalse($transport->lastRequest()?->headers->has('Authorization'));
    }

    public function test_keyless_operations_work_without_a_key(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope(['figure' => 'hd-180-1']));

        Furni::client(transport: $transport)->runtime()->call('figures.decode', ['figure' => 'hd-180-1']);

        self::assertSame(1, $transport->sentCount());
    }

    public function test_a_keyed_operation_without_a_key_fails_before_any_io(): void
    {
        $transport = new MockTransport();

        try {
            Furni::client(transport: $transport)->runtime()->call('furni.show', ['cn' => 'throne']);
            self::fail('expected MissingApiKeyException');
        } catch (MissingApiKeyException $e) {
            self::assertStringContainsString('furni.show', $e->getMessage());
        }
        self::assertSame(0, $transport->sentCount());
    }

    public function test_default_headers(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope([]));
        $client = Furni::client('k', appName: 'MyFansite/2.1', headers: ['X-Perimeter' => 'on'], transport: $transport);

        $client->runtime()->call('furni.categories');

        $headers = $transport->lastRequest()?->headers;
        self::assertNotNull($headers);
        self::assertSame('application/json', $headers->get('Accept'));
        self::assertSame('on', $headers->get('X-Perimeter'));
        self::assertStringStartsWith('MyFansite/2.1 furni-php/'.Version::SDK.' (php/'.PHP_VERSION.'; guzzle/'.\GuzzleHttp\ClientInterface::MAJOR_VERSION.')', (string) $headers->get('User-Agent'));
    }

    public function test_the_query_is_canonical(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope([]));
        $client = Furni::client('k', transport: $transport);

        $client->runtime()->call('furni.index', [], ['type' => 'floor', 'rare' => true, 'hotel' => 'nl', 'sort' => '-name', 'limit' => 48]);

        self::assertSame('https://api.furni.info/v1/furni?hotel=nl&limit=48&rare=true&sort=-name&type=floor', $transport->lastRequest()?->url);
    }

    public function test_the_key_never_survives_into_responses_or_exceptions(): void
    {
        $transport = (new MockTransport())->push(MockResponse::envelope([]), new \Furni\Exceptions\TransportException('reset', new \Furni\Http\Request('GET', 'https://x.test')));
        $client = Furni::client('v4.local.secret', transport: $transport, profile: \Furni\Profile::interactive()->with(transportRetries: 0));

        $envelope = $client->runtime()->call('furni.categories');
        self::assertStringNotContainsString('v4.local.secret', serialize($envelope->response->raw()));
        self::assertFalse($envelope->response->raw()->request?->headers->has('Authorization'));

        try {
            $client->runtime()->call('furni.categories');
            self::fail('expected TransportException');
        } catch (\Furni\Exceptions\TransportException $e) {
            self::assertFalse($e->request()->headers->has('Authorization'));
        }
    }
}
