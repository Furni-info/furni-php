<?php

declare(strict_types=1);

/**
 * Writes the generated documentation: docs/reference/MODELS.md and docs/reference/METHODS.md (the
 * model and method references, from the SDK's classes), the exception table in guide 5, and
 * docs/llms.txt and docs/llms-sdk.txt (the index and the combined text an LLM agent reads).
 *
 *     php tools/generate-model-reference.php
 *
 * ModelReferenceTest, MethodReferenceTest and LlmsDocsTest fail when a committed text differs from
 * what this writes.
 */

use Furni\Tests\Support\ErrorTable;
use Furni\Tests\Support\LlmsDocs;
use Furni\Tests\Support\MethodReference;
use Furni\Tests\Support\ModelReference;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
@mkdir("{$root}/docs/reference");
file_put_contents("{$root}/docs/reference/MODELS.md", ModelReference::markdown($root));
file_put_contents("{$root}/docs/reference/METHODS.md", MethodReference::markdown($root));
$errors = "{$root}/docs/guides/05-errors-and-missing-data.md";
file_put_contents($errors, ErrorTable::into((string) file_get_contents($errors), $root));
file_put_contents("{$root}/docs/llms.txt", LlmsDocs::index($root));
file_put_contents("{$root}/docs/llms-sdk.txt", LlmsDocs::combined($root));
echo "docs/reference/MODELS.md\ndocs/reference/METHODS.md\ndocs/guides/05-errors-and-missing-data.md\ndocs/llms.txt\ndocs/llms-sdk.txt\n";
