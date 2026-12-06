<?php

declare(strict_types=1);

namespace Furni\Tests\Unit\Http;

use Furni\Exceptions\TransportException;
use Furni\Exceptions\UnexpectedResponseException;
use Furni\Furni;
use Furni\Http\GuzzleTransport;
use Furni\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * The real Guzzle/curl stack against PHP's built-in web server on 127.0.0.1. No external network.
 */
final class GuzzleWiringTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $base = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::markTestSkipped('Cannot allocate a local port.');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, (int) strrpos($name, ':') + 1);

        $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/../../Support/echo-server.php'];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            self::markTestSkipped('Cannot start the PHP built-in server.');
        }
        self::$server = $process;
        self::$base = "http://127.0.0.1:{$port}/v1";

        for ($i = 0; $i < 100; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return;
            }
            usleep(50_000);
        }
        self::markTestSkipped('The PHP built-in server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    public function test_headers_and_canonical_query_reach_the_server(): void
    {
        $client = Furni::client('v4.local.key', baseUrl: self::$base, appName: 'Wiring/1', headers: ['X-Perimeter' => 'yes']);

        $result = $client->raw()->get('/echo', ['rare' => true, 'hotel' => 'nl']);
        $data = $result->data();

        self::assertIsArray($data);
        self::assertIsArray($data['headers']);
        self::assertSame('Bearer v4.local.key', $data['headers']['authorization']);
        self::assertSame('application/json', $data['headers']['accept']);
        self::assertSame('yes', $data['headers']['x-perimeter']);
        $userAgent = $data['headers']['user-agent'];
        self::assertIsString($userAgent);
        self::assertStringStartsWith('Wiring/1 furni-php/', $userAgent);
        self::assertSame('hotel=nl&rare=true', $data['query']);
        self::assertSame('01ECHOECHOECHOECHOECHOECHO', $result->response()->requestId());
        self::assertNotNull($result->response()->durationMs());
    }

    public function test_gzip_is_negotiated_and_decoded(): void
    {
        $response = (new GuzzleTransport())->send(new Request('GET', self::$base.'/gzip'));

        self::assertSame('{"compressed":true}', $response->body);
    }

    public function test_redirects_are_not_followed(): void
    {
        $client = Furni::client('k', baseUrl: self::$base);

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('redirect (HTTP 302 to https://login.example.test/)');
        $client->raw()->get('/redirect');
    }

    public function test_concurrent_requests_over_one_client(): void
    {
        $transport = new GuzzleTransport();
        $results = $transport->sendConcurrently([
            new Request('GET', self::$base.'/gzip'),
            new Request('GET', self::$base.'/nowhere'),
        ], 2);

        self::assertSame('{"compressed":true}', $results[0] instanceof TransportException ? null : $results[0]->body);
        self::assertSame(404, $results[1] instanceof TransportException ? null : $results[1]->status);
    }

    public function test_connection_refused_is_a_transport_exception(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket); // nothing listens here any more

        $this->expectException(TransportException::class);
        (new GuzzleTransport(connectTimeout: 1.0, timeout: 2.0))->send(new Request('GET', "http://{$name}/v1/meta/health"));
    }
}
