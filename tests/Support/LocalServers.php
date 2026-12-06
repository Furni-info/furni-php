<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

/**
 * Starts the local test servers (tests/Support/*-server.php) on free 127.0.0.1 ports. No external
 * network. Every server started is stopped by {@see stopAll()}.
 */
final class LocalServers
{
    /** @var list<resource> */
    private static array $processes = [];

    /**
     * PHP's built-in server with the echo router.
     *
     * @param array<string, string> $env e.g. ['ECHO_LOG' => $file]
     *
     * @return string the base URL, e.g. http://127.0.0.1:41234/v1
     */
    public static function echo(array $env = []): string
    {
        $port = self::freePort();

        return self::start([PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/echo-server.php'], $port, $env);
    }

    /** The non-blocking delayed server (/delay/{ms}/{id}, /stats, /reset). */
    public static function delayed(): string
    {
        $port = self::freePort();

        return self::start([PHP_BINARY, __DIR__.'/delayed-server.php', (string) $port], $port);
    }

    /** A 127.0.0.1 port nothing listens on (for connection-refused cases). */
    public static function closedPort(): int
    {
        return self::freePort();
    }

    public static function stopAll(): void
    {
        foreach (self::$processes as $process) {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }
        self::$processes = [];
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('Cannot allocate a local port.');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $env
     */
    private static function start(array $command, int $port, array $env = []): string
    {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env === [] ? null : [...getenv(), ...$env]);
        if (! is_resource($process)) {
            throw new \RuntimeException('Cannot start '.implode(' ', $command));
        }
        self::$processes[] = $process;
        for ($i = 0; $i < 100; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return "http://127.0.0.1:{$port}/v1";
            }
            usleep(50_000);
        }

        throw new \RuntimeException('The server did not start: '.implode(' ', $command));
    }
}
