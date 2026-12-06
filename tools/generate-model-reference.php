<?php

declare(strict_types=1);

/**
 * Writes the generated documentation: docs/reference/MODELS.md (the model and field reference,
 * from the SDK's classes).
 *
 *     php tools/generate-model-reference.php
 *
 * ModelReferenceTest fails when the committed text differs from what this writes.
 */

use Furni\Tests\Support\ModelReference;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
@mkdir("{$root}/docs/reference");
file_put_contents("{$root}/docs/reference/MODELS.md", ModelReference::markdown($root));
echo "docs/reference/MODELS.md\n";
