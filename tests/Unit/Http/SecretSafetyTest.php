<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Exceptions\TransportException;
use Furni\Furni;
use Furni\Http\GuzzleTransport;
use Furni\Profile;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * The API key must never be recoverable from anything the SDK hands back: exception messages,
 * previous-exception chains, var_dump / print_r / var_export output or stack traces, through the
 * real Guzzle transport path.
 */
final class SecretSafetyTest extends TestCase
{
    private const KEY = 'v4.local.DUMMY-SECRET-KEY-do-not-leak';

    private string|false $ignoreArgs = false;

    protected function setUp(): void
    {
        // Development php.ini captures stack-trace arguments; make sure we test that configuration.
        $this->ignoreArgs = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        if ($this->ignoreArgs !== false) {
            ini_set('zend.exception_ignore_args', $this->ignoreArgs);
        }
    }

    private function failingClient(): \Furni\Client
    {
        // Guzzle's own exception carries the PSR-7 request exactly as sent, Authorization included.
        $handler = new MockHandler([
            static fn(RequestInterface $request): ConnectException => new ConnectException('cURL error 7: Failed to connect to api.furni.info port 443', $request),
        ]);

        return Furni::client(self::KEY, transport: new GuzzleTransport(handler: $handler), profile: Profile::interactive()->with(transportRetries: 0));
    }

    private static function dump(Throwable $e): string
    {
        ob_start();
        var_dump($e);
        $out = (string) ob_get_clean();
        $out .= print_r($e, true);
        $out .= self::export($e);
        $out .= $e->getTraceAsString();
        for ($p = $e; $p !== null; $p = $p->getPrevious()) {
            $out .= $p->getMessage().$p::class;
        }

        return $out;
    }

    /** var_export() warns on the circular references a stack trace contains; the output is still complete. */
    private static function export(mixed $value): string
    {
        set_error_handler(static fn(): bool => true, E_WARNING);
        try {
            return var_export($value, true);
        } finally {
            restore_error_handler();
        }
    }

    public function test_the_client_object_graph_never_holds_the_key(): void
    {
        $client = $this->failingClient();

        ob_start();
        var_dump($client);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString('DUMMY-SECRET-KEY', $dump.print_r($client, true).self::export($client));
        self::assertSame(self::KEY, $client->config()->apiKey?->reveal(), 'the key is still usable by the SDK');
    }

    public function test_transport_failures_never_expose_the_key(): void
    {
        try {
            $this->failingClient()->meta()->quota()->get();
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertStringNotContainsString('DUMMY-SECRET-KEY', self::dump($e));
            self::assertFalse($e->request()->headers->has('Authorization'));
        }
    }

    public function test_diagnostics_survive_sanitization(): void
    {
        try {
            $this->failingClient()->meta()->quota()->get();
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertStringContainsString('cURL error 7: Failed to connect', $e->getMessage());
            self::assertSame(ConnectException::class, $e->diagnostics()['type']);
            self::assertSame(7, $e->diagnostics()['errno']);
            self::assertSame('meta.quota', $e->request()->operation);
            self::assertStringStartsWith('https://api.furni.info/v1/meta/quota', $e->request()->url);
        }
    }

    public function test_the_transport_itself_never_retains_the_key(): void
    {
        // Even used directly (outside the SDK pipeline), the transport scrubs what it retains.
        $handler = new MockHandler([static fn(RequestInterface $r): ConnectException => new ConnectException('boom', $r)]);
        $request = (new \Furni\Http\Request('GET', 'https://api.furni.info/v1/meta/quota'))->withHeader('Authorization', 'Bearer '.self::KEY);

        try {
            (new GuzzleTransport(handler: $handler))->send($request);
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertNull($e->getPrevious(), 'the Guzzle exception (holding the PSR request) is not chained');
            self::assertFalse($e->request()->headers->has('Authorization'));
            self::assertStringNotContainsString('DUMMY-SECRET-KEY', var_export($e->request(), true));
        }
    }

    public function test_headers_redact_authorization_when_dumped(): void
    {
        $headers = new \Furni\Http\Headers(['Authorization' => 'Bearer '.self::KEY, 'Accept' => 'application/json']);

        self::assertStringNotContainsString('DUMMY-SECRET-KEY', print_r($headers, true));
        self::assertSame('Bearer '.self::KEY, $headers->get('Authorization'), 'the value itself stays usable');
    }

    /** Generic extra headers (e.g. what an access perimeter requires) are credentials too. */
    private const EXTRA = ['X-Perimeter-Client-Id' => 'DUMMY-PERIMETER-ID-7f3a', 'X-Perimeter-Client-Secret' => 'DUMMY-PERIMETER-SECRET-9c1e'];

    private function failingClientWithExtraHeaders(): \Furni\Client
    {
        $handler = new MockHandler(array_fill(0, 2, static fn(RequestInterface $request): ConnectException => new ConnectException('cURL error 7: Failed to connect', $request)));

        return Furni::client(self::KEY, headers: self::EXTRA, transport: new GuzzleTransport(handler: $handler), profile: Profile::interactive()->with(transportRetries: 0));
    }

    private static function assertNoExtraHeaderValues(string $dump): void
    {
        self::assertStringNotContainsString('DUMMY-PERIMETER-ID', $dump);
        self::assertStringNotContainsString('DUMMY-PERIMETER-SECRET', $dump);
    }

    public function test_transport_failures_never_expose_extra_headers_on_keyless_operations(): void
    {
        try {
            $this->failingClientWithExtraHeaders()->meta()->health()->get();
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertNoExtraHeaderValues(self::dump($e));
            self::assertFalse($e->request()->headers->has('X-Perimeter-Client-Secret'));
        }
    }

    public function test_transport_failures_never_expose_extra_headers_on_keyed_operations(): void
    {
        try {
            $this->failingClientWithExtraHeaders()->meta()->quota()->get();
            self::fail('expected TransportException');
        } catch (TransportException $e) {
            self::assertNoExtraHeaderValues(self::dump($e));
            self::assertStringNotContainsString('DUMMY-SECRET-KEY', self::dump($e));
        }
    }

    public function test_api_exceptions_and_results_never_hold_extra_headers(): void
    {
        // A transport that, like the Guzzle one, retains nothing it was sent (MockTransport records
        // every request verbatim by design, which would put the values in the object graph).
        $transport = new class implements \Furni\Http\Transport {
            public bool $sawSecret = false;

            /** @var list<\Furni\Http\Response> */
            public array $queue;

            public function __construct()
            {
                $this->queue = [
                    \Furni\Testing\MockResponse::problem(503, 'temporarily-unavailable', 'Preparing.'),
                    \Furni\Testing\MockResponse::json(200, \Furni\Tests\Support\Fixtures::json('meta.health.json')),
                ];
            }

            public function send(\Furni\Http\Request $request): \Furni\Http\Response
            {
                $this->sawSecret = $request->headers->get('X-Perimeter-Client-Secret') === 'DUMMY-PERIMETER-SECRET-9c1e';

                return array_shift($this->queue) ?? throw new \LogicException('queue empty');
            }

            public function sendConcurrently(array $requests, int $maxInFlight): array
            {
                return array_map($this->send(...), $requests);
            }
        };
        $client = Furni::client(self::KEY, headers: self::EXTRA, transport: $transport, profile: Profile::interactive()->with(unavailableRetries: 0), sleeper: new \Furni\Testing\FakeSleeper());

        try {
            $client->meta()->health()->get();
            self::fail('expected an API exception');
        } catch (\Furni\Exceptions\FurniApiException $e) {
            self::assertNoExtraHeaderValues(self::dump($e));
        }
        $health = $client->meta()->health()->get();
        ob_start();
        var_dump($health);
        self::assertNoExtraHeaderValues((string) ob_get_clean().print_r($health, true).self::export($health));
        self::assertTrue($transport->sawSecret, 'still sent on the wire');
    }

    public function test_config_and_client_dumps_never_show_extra_header_values(): void
    {
        $client = $this->failingClientWithExtraHeaders();
        ob_start();
        var_dump($client);
        self::assertNoExtraHeaderValues((string) ob_get_clean().print_r($client, true).self::export($client));
    }

    public function test_header_dumps_are_default_deny(): void
    {
        $headers = new \Furni\Http\Headers([
            ...self::EXTRA,
            'Cookie' => 'CF_Authorization=DUMMY-PERIMETER-SECRET-jwt',
            'Set-Cookie' => 'CF_Authorization=DUMMY-PERIMETER-ID-jwt; HttpOnly',
            'Accept' => 'application/json',
            'X-Request-Id' => '01J0000000000000000000000',
            'RateLimit' => '"burst";r=9;t=1',
        ]);
        $dump = print_r($headers, true).self::export($headers->__debugInfo());

        self::assertNoExtraHeaderValues($dump);
        self::assertStringContainsString('application/json', $dump, 'protocol headers stay readable');
        self::assertStringContainsString('01J0000000000000000000000', $dump);
        self::assertStringContainsString('"burst";r=9;t=1', $dump);
        self::assertStringContainsString('X-Perimeter-Client-Secret', $dump, 'names are shown, values are not');

        $request = new \Furni\Http\Request('GET', 'https://api.furni.info/v1/meta/health', $headers);
        self::assertNoExtraHeaderValues(print_r($request, true));
    }
}
