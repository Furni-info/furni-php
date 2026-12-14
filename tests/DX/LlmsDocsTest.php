<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Tests\Support\LlmsDocs;
use PHPUnit\Framework\TestCase;

/**
 * docs/llms.txt and docs/llms-sdk.txt are what an LLM agent starts from. They are generated
 * (`php tools/generate-model-reference.php`), so they cannot disagree with the guides or the method
 * reference, and they ship in the Composer package.
 */
final class LlmsDocsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function test_the_committed_index_and_combined_text_are_current(): void
    {
        self::assertSame(LlmsDocs::index($this->root), (string) file_get_contents("{$this->root}/docs/llms.txt"), 'run php tools/generate-model-reference.php');
        self::assertSame(LlmsDocs::combined($this->root), (string) file_get_contents("{$this->root}/docs/llms-sdk.txt"), 'run php tools/generate-model-reference.php');
    }

    public function test_every_link_in_the_index_exists_and_every_guide_is_listed(): void
    {
        $index = (string) file_get_contents("{$this->root}/docs/llms.txt");
        preg_match_all('/\]\(([^)#]+)\)/', $index, $m);

        foreach ($m[1] as $link) {
            self::assertFileExists("{$this->root}/docs/{$link}");
        }
        foreach (glob("{$this->root}/docs/guides/[0-9]*.md") ?: [] as $guide) {
            self::assertStringContainsString('guides/'.basename($guide), $index, basename($guide).' is not in the index');
        }
    }

    public function test_the_install_line_is_the_one_that_resolves_while_only_a_beta_exists(): void
    {
        foreach (['docs/guides/01-getting-started.md', 'docs/llms.txt', 'README.md'] as $file) {
            self::assertStringContainsString(LlmsDocs::INSTALL, (string) file_get_contents("{$this->root}/{$file}"), "{$file} names the install line");
        }
    }

    public function test_the_guides_the_method_reference_and_the_index_ship_in_the_package(): void
    {
        $attributes = (string) file_get_contents("{$this->root}/.gitattributes");
        foreach (['/docs export-ignore', '/docs/guides export-ignore', '/docs/reference export-ignore', '/docs/llms'] as $pattern) {
            self::assertStringNotContainsString($pattern, $attributes, "{$pattern} would keep the docs out of vendor/");
        }
    }

    public function test_the_published_text_has_no_stripped_reference_left_behind(): void
    {
        $files = array_merge(glob("{$this->root}/docs/guides/*.md") ?: [], glob("{$this->root}/docs/*.md") ?: [], [$this->root.'/README.md']);
        foreach ($files as $file) {
            $text = (string) preg_replace('/```.*?```/s', '', (string) file_get_contents($file));
            self::assertDoesNotMatchRegularExpression('/\w \.(?:\s|$)|\(\s*,|,\s*\)/', $text, basename($file).' has a sentence with a gap where a reference was removed');
        }
    }

    public function test_guide_5_lists_every_exception_the_sdk_throws(): void
    {
        $guide = (string) file_get_contents("{$this->root}/docs/guides/05-errors-and-missing-data.md");

        self::assertStringContainsString(\Furni\Tests\Support\ErrorTable::markdown($this->root), $guide, 'run php tools/generate-model-reference.php');
        self::assertStringContainsString('`PrivateProfileException`', $guide);
    }
}
