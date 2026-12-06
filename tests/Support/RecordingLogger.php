<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * A PSR-3 logger that keeps every line, for assertions. Compatible with psr/log 1, 2 and 3.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<array-key, mixed>}> */
    public array $lines = [];

    public bool $throws = false;

    /**
     * @param mixed                   $level
     * @param string|\Stringable      $message
     * @param array<array-key, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        if ($this->throws) {
            throw new \RuntimeException('the logger is broken');
        }
        $this->lines[] = ['level' => is_string($level) ? $level : 'unknown', 'message' => (string) $message, 'context' => $context];
    }

    /** @return list<string> "level: message" */
    public function summary(): array
    {
        return array_map(static fn(array $l): string => "{$l['level']}: {$l['message']}", $this->lines);
    }

    /** Everything logged, as one string (for secret scans). */
    public function dump(): string
    {
        return print_r($this->lines, true).json_encode($this->lines);
    }
}
