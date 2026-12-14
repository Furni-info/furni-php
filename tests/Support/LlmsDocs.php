<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

/**
 * The two texts an LLM agent starts from, generated so they cannot drift:
 *
 * - docs/llms.txt: the index (llmstxt.org format): what the SDK is, how to install it, the guides in
 *   reading order (titles and one-line summaries come from the guide files and the guides' README),
 *   the references;
 * - docs/llms-sdk.txt: that index, every guide and the method reference in one file, for an agent
 *   that can fetch one URL but not follow links.
 *
 * `tools/generate-model-reference.php` writes both; LlmsDocsTest fails when either is stale.
 */
final class LlmsDocs
{
    public const INSTALL = 'composer require furni/furni-php:^1.0@beta';

    public static function index(string $root): string
    {
        $out = "# Furni.info PHP SDK\n\n"
            ."> The official PHP SDK for the Furni.info API, the Habbo developer platform: typed results, pagination, caching, rate-limit handling and test fixtures. PHP 8.2 or newer.\n\n"
            .'Install it with `'.self::INSTALL."` (until a stable 1.0 is tagged, Composer needs the `@beta` stability flag to select a beta release), then create one client:\n\n"
            ."```php\n"
            ."use Furni\\Furni;\n\n"
            ."\$client = Furni::client(getenv('FURNI_API_KEY'), appName: 'MyFansite/1.0');\n"
            ."```\n\n"
            ."These files ship in the Composer package, in `vendor/furni/furni-php/docs/`, so they describe the version you have installed. The whole set in one file, for an agent that cannot follow links, is [llms-sdk.txt](llms-sdk.txt).\n\n"
            ."## Guides, in reading order\n\n";
        foreach (self::guides($root) as [$file, $title, $learn]) {
            $out .= "- [{$title}](guides/{$file})".($learn === '' ? '' : ": {$learn}")."\n";
        }
        $out .= "\n## Reference\n\n"
            ."- [Method reference](reference/METHODS.md): every public method of every resource family with its parameters, return type and the exceptions it declares, and the map from API error slugs to exception classes. Look methods up here rather than guessing.\n"
            ."- [Model and field reference](reference/MODELS.md): every result and data class, its fields, their types and what null means.\n"
            ."- [Compatibility](COMPATIBILITY.md): supported PHP, Guzzle and Laravel versions.\n"
            ."\n## Optional\n\n"
            ."- [Changelog](../CHANGELOG.md): what changed in each release.\n"
            ."- [README](../README.md): overview and a first example.\n";

        return $out;
    }

    public static function combined(string $root): string
    {
        $out = self::index($root)."\n\n---\n\n# The guides\n";
        foreach (self::guides($root) as [$file]) {
            $out .= "\n\n---\n\n<!-- docs/guides/{$file} -->\n\n".trim((string) file_get_contents("{$root}/docs/guides/{$file}"))."\n";
        }

        return $out."\n\n---\n\n<!-- docs/reference/METHODS.md -->\n\n".trim((string) file_get_contents("{$root}/docs/reference/METHODS.md"))."\n";
    }

    /** @return list<array{string, string, string}> file, title, what you will learn: in the guides README's order */
    private static function guides(string $root): array
    {
        $readme = (string) file_get_contents("{$root}/docs/guides/README.md");
        preg_match_all('/^\|\s*\d+\s*\|\s*\[([^\]]+)\]\(([^)]+\.md)\)\s*\|\s*(.*?)\s*\|\s*$/m', $readme, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $title, $file, $learn]) {
            $out[] = [$file, $title, $learn];
        }
        if ($out === []) {
            throw new \LogicException('docs/guides/README.md lists no guides.');
        }

        return $out;
    }
}
