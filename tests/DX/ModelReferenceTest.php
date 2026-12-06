<?php

declare(strict_types=1);

namespace Furni\Tests\DX;

use Furni\Tests\Support\ModelReference;
use PHPUnit\Framework\TestCase;

/**
 * docs/reference/MODELS.md is generated from the models: it fails here when a field, type or
 * docblock changed without regenerating it (`php tools/generate-model-reference.php`).
 */
final class ModelReferenceTest extends TestCase
{
    public function test_the_committed_reference_is_current(): void
    {
        $root = dirname(__DIR__, 2);

        self::assertSame(ModelReference::markdown($root), (string) file_get_contents("{$root}/docs/reference/MODELS.md"), 'run php tools/generate-model-reference.php');
    }

    public function test_it_documents_the_profile_groups_and_their_states(): void
    {
        $reference = ModelReference::markdown(dirname(__DIR__, 2));

        foreach (['### UserProfile', '`counts` | `?UserCounts`', '`collected` | `?UserCollected`', '### UserCounts', 'groupState(UserGroup $group): ?GroupAvailability', '### GroupAvailability', '`complete` | `bool`'] as $needle) {
            self::assertStringContainsString($needle, $reference);
        }
    }
}
