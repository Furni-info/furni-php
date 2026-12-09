<?php

declare(strict_types=1);

namespace FurniClubV2\Tests;

use PHPUnit\Framework\TestCase;

/**
 * A guard on the templates: an API string reaches the page through e() or through one of the site's own
 * HTML helpers (art(), avatar(), ref_name() …, which HostileDataTest checks the output of). In every
 * `<?= … ?>`, outside a ternary's condition, the text fields the API sends (names, mottos, descriptions,
 * ids, urls) may appear only as an argument to a function call; a template that echoes one bare, or
 * through a function that passes text on unchanged (ucfirst, trim, sprintf …), fails here.
 */
final class TemplateEscapingTest extends TestCase
{
    private const TEXT_FIELDS = 'name|nameHotel|motto|description|title|label|text|previousName|summary|owner|url|reason|message|id|code|classname|slug|detail|figure|badgeCode|habboId|hotel';

    public function test_templates_echo_no_api_text_without_e(): void
    {
        $root = dirname(__DIR__);
        $files = array_merge(glob($root.'/public/*.php') ?: [], glob($root.'/lib/*.php') ?: []);
        self::assertGreaterThan(50, count($files));
        $bare = [];
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match_all('/<\?=\s*(.*?)\s*\?>/s', $source, $echoes, PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }
            foreach ($echoes[1] as [$expression, $offset]) {
                if (self::isBare($expression)) {
                    $bare[] = basename($file).':'.(substr_count(substr($source, 0, $offset), "\n") + 1).' `'.trim(preg_replace('/\s+/', ' ', $expression) ?? '').'`';
                }
            }
        }
        self::assertSame([], $bare, "These echo an API text field without e():\n".implode("\n", $bare));
    }

    public function test_the_guard_sees_a_bare_echo(): void
    {
        self::assertTrue(self::isBare('$room->name'));
        self::assertTrue(self::isBare('$room->owner?->name'));
        self::assertTrue(self::isBare("\$ok ? ' x' : \$room->owner?->name"));
        self::assertTrue(self::isBare('ucfirst($room->name)'));
        self::assertFalse(self::isBare('e($room->name)'));
        self::assertFalse(self::isBare("\$ok ? ' selected' : e(\$room->owner?->name)"));
        self::assertFalse(self::isBare("\$room->name === null ? 'none' : e(\$room->name)"));
        self::assertFalse(self::isBare('art(furni_image($item->furni->id), ref_name($item->furni))'));
    }

    private static function isBare(string $expression): bool
    {
        $rest = self::withoutCalls(self::withoutCondition(self::withoutStrings($expression)));

        return preg_match('/(?:->|\?->)\s*(?:'.self::TEXT_FIELDS.')\b(?!\s*\()/', $rest) === 1;
    }

    /** The expression with its quoted strings emptied, so words inside them never count. */
    private static function withoutStrings(string $expression): string
    {
        return (string) preg_replace(['/\'(?:[^\'\\\\]|\\\\.)*\'/s', '/"(?:[^"\\\\]|\\\\.)*"/s'], ["''", '""'], $expression);
    }

    /** The expression after its first ` ? `: a ternary's condition is compared, not printed. */
    private static function withoutCondition(string $expression): string
    {
        return preg_match('/^.*?\s\?\s(.*)$/s', $expression, $m) === 1 ? $m[1] : $expression;
    }

    /** The expression with every call removed (its arguments are the callee's to escape), except calls that pass text on unchanged. */
    private static function withoutCalls(string $expression): string
    {
        $transparent = ['ucfirst', 'strtoupper', 'strtolower', 'trim', 'sprintf', 'implode', 'substr', 'mb_substr', 'str_replace', 'nl2br'];
        $offset = 0;
        while (preg_match('/(?<![A-Za-z0-9_>$:])([A-Za-z_][A-Za-z0-9_\\\\]*)\(/', $expression, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $m[0][1];
            if (in_array(strtolower($m[1][0]), $transparent, true)) {
                $offset = $start + strlen($m[0][0]);

                continue;
            }
            $depth = 0;
            $end = null;
            for ($i = $start + strlen($m[1][0]), $n = strlen($expression); $i < $n; $i++) {
                if ($expression[$i] === '(') {
                    ++$depth;
                } elseif ($expression[$i] === ')' && --$depth === 0) {
                    $end = $i;
                    break;
                }
            }
            $expression = substr($expression, 0, $start).'CALL'.($end === null ? '' : substr($expression, $end + 1));
            $offset = $start;
        }

        return $expression;
    }
}
