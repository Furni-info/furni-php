<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Tests\Support\MethodReference;
use PHPUnit\Framework\TestCase;

/**
 * docs/reference/METHODS.md is generated from the classes: it fails here when a public method, its
 * parameters, its return type or its declared exceptions changed without regenerating it
 * (`php tools/generate-model-reference.php`).
 */
final class MethodReferenceTest extends TestCase
{
    public function test_the_committed_method_reference_is_current(): void
    {
        $root = dirname(__DIR__, 2);

        self::assertSame(MethodReference::markdown($root), (string) file_get_contents("{$root}/docs/reference/METHODS.md"), 'run php tools/generate-model-reference.php');
    }

    public function test_it_lists_the_methods_an_agent_looks_for_and_the_error_map(): void
    {
        $reference = MethodReference::markdown(dirname(__DIR__, 2));

        foreach ([
            '## Client',
            '`hotel(Hotel|string $hotel): HotelContext`',
            '## Badges',
            '## Furni',
            '`similar(',
            '| `NotFoundException` | `FurniApiException` | HTTP 404, slug `not-found` |',
            '| `RateLimitExceededException` | `FurniApiException` | HTTP 429, slug `rate-limit-exceeded` |',
            '| `ConfigurationException` | `InvalidArgumentException` | no API answer',
            '## Namespaces',
            '## Enums',
            "- `SearchKind`: `Users = 'users'`",
            '`PriceState`',
            '**Since 1.0.0-beta.2.**',
        ] as $needle) {
            self::assertStringContainsString($needle, $reference);
        }
    }

    public function test_a_generated_line_has_no_unfinished_docblock_markup(): void
    {
        $reference = MethodReference::markdown(dirname(__DIR__, 2));

        self::assertDoesNotMatchRegularExpression('/\{@|[,<(]`?$/m', $reference, 'a summary or a type was cut or left a tag behind');
    }
}
