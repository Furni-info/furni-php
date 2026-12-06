<?php

declare(strict_types=1);

namespace FurniClub;

/** Maps a path to a page class and its decoded parameters. */
final class Router
{
    /** @var array<string, class-string<Page>> pattern => page; `{name}` matches one path segment */
    private const ROUTES = [
        '/' => Pages\HomePage::class,
        '/furni' => Pages\CataloguePage::class,
        '/furni/{classname}' => Pages\FurniPage::class,
        '/bundles' => Pages\BundlesPage::class,
        '/bundles/{code}' => Pages\BundlePage::class,
        '/crafting' => Pages\CraftingPage::class,
        '/crafting/recipes' => Pages\RecipesPage::class,
        '/crafting/recipes/{output}' => Pages\RecipePage::class,
        '/crafting/tables/{classname}' => Pages\TablePage::class,
        '/about' => Pages\AboutPage::class,
    ];

    /** @return array{0: class-string<Page>, 1: array<string, string>}|null */
    public static function match(string $path): ?array
    {
        $path = $path === '/' ? '/' : rtrim($path, '/');
        foreach (self::ROUTES as $pattern => $page) {
            $regex = '#^'.preg_replace('#\\\{(\w+)\\\}#', '(?P<$1>[^/]+)', preg_quote($pattern, '#')).'$#';
            if (preg_match($regex, $path, $m)) {
                return [$page, array_filter($m, static fn(int|string $k): bool => is_string($k), ARRAY_FILTER_USE_KEY)];
            }
        }

        return null;
    }
}
