<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use PHPUnit\Framework\TestCase;

/**
 * The guides stay consistent with the code they show: the Laravel guide's files are the verified
 * recipe files, byte for byte; every executed example a guide names exists; guide links resolve.
 */
final class GuideDocumentsTest extends TestCase
{
    private const GUIDES = __DIR__.'/../../docs/guides';

    private const ROOT = __DIR__.'/../..';

    public function test_the_laravel_guide_shows_the_verified_recipe_files(): void
    {
        $guide = (string) file_get_contents(self::GUIDES.'/11-laravel.md');
        preg_match_all('/\\*\\*`([^`]+\\.php)`\\*\\*\\n\\n```php\\n(.*?)```\\n/s', $guide, $blocks, PREG_SET_ORDER);

        $shown = [];
        foreach ($blocks as [, $path, $code]) {
            $shown[] = $path;
            self::assertSame((string) file_get_contents(self::ROOT.'/examples/laravel/'.$path), $code, "{$path} in the guide differs from examples/laravel/{$path}");
        }
        self::assertSame(['config/furni.php', 'app/Providers/FurniServiceProvider.php', 'app/Http/Controllers/FurniController.php', 'app/Jobs/SyncCatalogue.php', 'routes/console.php', 'app/Jobs/WatchMarket.php'], $shown);
    }

    public function test_the_recipe_keeps_credentials_in_the_environment(): void
    {
        $config = (string) file_get_contents(self::ROOT.'/examples/laravel/config/furni.php');

        self::assertStringContainsString("'key' => env('FURNI_API_KEY')", $config);
        self::assertDoesNotMatchRegularExpression('/v4\.(local|public)\./', $config.file_get_contents(self::ROOT.'/examples/laravel/app/Providers/FurniServiceProvider.php'));
    }

    public function test_named_examples_exist_and_links_resolve(): void
    {
        foreach (glob(self::GUIDES.'/*.md') ?: [] as $file) {
            $text = (string) file_get_contents($file);
            preg_match_all('/Executed in CI: `([^`]+)`/', $text, $executed);
            foreach ($executed[1] as $path) {
                self::assertFileExists(self::ROOT.'/'.$path, basename($file).' names an executed example that does not exist');
            }
            preg_match_all('/\]\(([^)#]+\.md)\)/', $text, $links);
            foreach ($links[1] as $link) {
                self::assertFileExists(self::GUIDES.'/'.$link, basename($file)." links to {$link}");
            }
        }
    }

    public function test_the_index_lists_every_guide(): void
    {
        $index = (string) file_get_contents(self::GUIDES.'/README.md');
        foreach (glob(self::GUIDES.'/[0-9][0-9]-*.md') ?: [] as $file) {
            self::assertStringContainsString('('.basename($file).')', $index);
        }
    }
}
