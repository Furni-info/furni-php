<?php

declare(strict_types=1);

namespace FurniClub;

/**
 * Reads `KEY=value` lines from a dotenv-style file, such as the SDK repository's local `.env`,
 * without putting anything into the process environment. It supports comments, `export`,
 * and single- or double-quoted values. It does not do variable interpolation.
 */
final class EnvFile
{
    /** @return array<string, string> */
    public static function read(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }
        $values = [];
        foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (! preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }
            $values[$m[1]] = self::value($m[2]);
        }

        return $values;
    }

    private static function value(string $raw): string
    {
        $quote = $raw[0] ?? '';
        if (($quote === '"' || $quote === "'") && ($end = strrpos($raw, $quote)) > 0) {
            $inner = substr($raw, 1, $end - 1);

            return $quote === '"' ? stripcslashes($inner) : $inner;
        }

        // Unquoted: an inline comment starts at " #".
        return trim((string) preg_replace('/\s+#.*$/', '', $raw));
    }
}
