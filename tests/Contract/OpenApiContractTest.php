<?php

declare(strict_types=1);

namespace Furni\Tests\Contract;

use Furni\Enums\AvailabilityReason;
use Furni\Exceptions\ExceptionMapper;
use Furni\Operations\Operation;
use Furni\Operations\Operations;
use Furni\Operations\ParamType;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Yaml\Yaml;

/**
 * The SDK against the published OpenAPI description of the Furni.info API (`openapi.yaml` beside
 * this file, a copy of the document the API publishes). Offline: nothing here needs the network.
 *
 * It fails when an operation, a query parameter, an allowed value, an error slug or an
 * availability reason the SDK relies on is missing from the document, and when a recorded
 * response in tests/Fixtures does not match its response schema.
 */
final class OpenApiContractTest extends TestCase
{
    private const FILE = __DIR__.'/openapi.yaml';

    /** @var array<mixed>|null */
    private static ?array $document = null;

    /** @return array<mixed> */
    private static function document(): array
    {
        if (self::$document === null) {
            $parsed = Yaml::parseFile(self::FILE);
            self::$document = is_array($parsed) ? $parsed : [];
        }

        return self::$document;
    }

    /**
     * Every operation of the contract: operationId => [path, path item, operation].
     *
     * @return array<string, array{path: string, method: string, operation: array<mixed>, item: array<mixed>}>
     */
    private static function operations(): array
    {
        $out = [];
        $paths = self::document()['paths'] ?? [];
        foreach (self::arr($paths) as $path => $item) {
            $item = self::arr($item);
            foreach ($item as $method => $operation) {
                if (is_array($operation) && isset($operation['operationId']) && is_string($operation['operationId'])) {
                    $out[$operation['operationId']] = ['path' => (string) $path, 'method' => strtoupper((string) $method), 'operation' => $operation, 'item' => $item];
                }
            }
        }

        return $out;
    }

    /** @return array<mixed> */
    private static function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return array<mixed> */
    private static function resolve(mixed $node): array
    {
        if (is_array($node) && isset($node['$ref']) && is_string($node['$ref']) && str_starts_with($node['$ref'], '#/')) {
            $at = self::document();
            foreach (explode('/', substr($node['$ref'], 2)) as $key) {
                $at = is_array($at) ? ($at[str_replace(['~1', '~0'], ['/', '~'], $key)] ?? null) : null;
            }

            return is_array($at) ? $at : [];
        }

        return is_array($node) ? $node : [];
    }

    /**
     * The parameters of an operation (path item first, then its own): `in:name` => parameter.
     *
     * @param array{operation: array<mixed>, item: array<mixed>} $contract
     *
     * @return array<string, array<mixed>>
     */
    private static function parameters(array $contract): array
    {
        $out = [];
        foreach ([$contract['item']['parameters'] ?? [], $contract['operation']['parameters'] ?? []] as $list) {
            foreach (is_array($list) ? $list : [] as $declared) {
                $parameter = self::resolve($declared);
                if (isset($parameter['in'], $parameter['name']) && is_string($parameter['in']) && is_string($parameter['name'])) {
                    $out["{$parameter['in']}:{$parameter['name']}"] = $parameter;
                }
            }
        }

        return $out;
    }

    public function test_the_document_is_an_openapi_3_1_description_with_operations(): void
    {
        self::assertSame('3.1.0', self::document()['openapi'] ?? null);
        self::assertGreaterThan(100, count(self::operations()));
    }

    public function test_every_sdk_operation_is_in_the_contract_at_the_same_path(): void
    {
        $contract = self::operations();
        foreach (Operations::all() as $id => $operation) {
            self::assertArrayHasKey($id, $contract, "{$id} is not an operation of the OpenAPI document");
            self::assertSame(['GET', $operation->path], [$contract[$id]['method'], $contract[$id]['path']], "{$id} is served elsewhere in the OpenAPI document");
        }
    }

    public function test_every_path_parameter_and_query_parameter_the_sdk_sends_is_declared(): void
    {
        $contract = self::operations();
        foreach (Operations::all() as $id => $operation) {
            $declared = self::parameters($contract[$id] ?? ['operation' => [], 'item' => []]);
            foreach ($operation->pathParams() as $name) {
                self::assertArrayHasKey("path:{$name}", $declared, "{$id}: path parameter {$name} is not declared");
            }
            foreach ($operation->params as $param) {
                self::assertArrayHasKey("query:{$param->name}", $declared, "{$id}: query parameter {$param->name} is not declared");
                self::assertTrue(($declared["query:{$param->name}"]['required'] ?? false) === $param->required || ! $param->required, "{$id}: {$param->name} is required in the SDK but optional in the document");
            }
        }
    }

    public function test_the_values_the_sdk_allows_are_values_the_contract_lists(): void
    {
        $contract = self::operations();
        $checked = 0;
        foreach (Operations::all() as $id => $operation) {
            $declared = self::parameters($contract[$id] ?? ['operation' => [], 'item' => []]);
            foreach ($operation->params as $param) {
                if ($param->allowed === [] || ! in_array($param->type, [ParamType::Enum, ParamType::Sort, ParamType::Include], true)) {
                    continue;
                }
                $schema = self::resolve($declared["query:{$param->name}"]['schema'] ?? null);
                $listed = self::listedValues($schema);
                if ($listed === null) {
                    continue;
                }
                ++$checked;
                $missing = array_values(array_diff($param->allowed, $listed));
                self::assertSame([], $missing, "{$id}: {$param->name} allows values the document does not list");
            }
        }
        self::assertGreaterThan(20, $checked, 'the check reached the enumerated parameters');
    }

    /**
     * The values a parameter schema lists: an `enum`, or the enum of its array items; null when it lists none.
     *
     * @param array<mixed> $schema
     *
     * @return list<string>|null
     */
    private static function listedValues(array $schema): ?array
    {
        $enum = $schema['enum'] ?? self::resolve($schema['items'] ?? null)['enum'] ?? null;
        if (! is_array($enum)) {
            return null;
        }
        $values = [];
        foreach ($enum as $value) {
            if (is_string($value) || is_int($value)) {
                // A sort lists `name` and the SDK also sends `-name`.
                $values[] = (string) $value;
                $values[] = '-'.$value;
            }
        }

        return $values;
    }

    public function test_every_error_slug_the_sdk_maps_is_a_slug_the_contract_documents(): void
    {
        $documented = self::documentedSlugs();
        $mapped = array_keys(self::arr((new ReflectionClass(ExceptionMapper::class))->getConstant('BY_SLUG')));
        self::assertGreaterThan(20, count($mapped));
        self::assertSame([], array_values(array_diff($mapped, $documented)), 'error slugs the SDK maps that the OpenAPI document does not list');
    }

    public function test_every_availability_reason_the_sdk_knows_is_documented(): void
    {
        $text = (string) file_get_contents(self::FILE);
        $missing = [];
        foreach (AvailabilityReason::cases() as $case) {
            if ($case->value !== '' && ! str_contains($text, $case->value)) {
                $missing[] = $case->value;
            }
        }
        self::assertSame([], $missing, 'availability reasons the SDK knows that the OpenAPI document never mentions');
    }

    /** @return list<string> */
    private static function documentedSlugs(): array
    {
        $slugs = [];
        $walk = static function (mixed $node) use (&$walk, &$slugs): void {
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if ($key === 'x-furni-slugs' && is_array($value)) {
                    foreach ($value as $slug) {
                        if (is_string($slug)) {
                            $slugs[] = $slug;
                        }
                    }
                } else {
                    $walk($value);
                }
            }
        };
        $walk(self::document());

        return array_values(array_unique($slugs));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtureFiles(): iterable
    {
        $files = glob(__DIR__.'/../Fixtures/*.json') ?: [];
        sort($files);
        foreach ($files as $file) {
            yield basename($file) => [$file];
        }
    }

    /**
     * Recorded responses in tests/Fixtures: each is the body of a successful response of the
     * operation its name routes to, and must match that response's schema.
     *
     */
    #[DataProvider('fixtureFiles')]
    public function test_a_recorded_response_matches_its_response_schema(string $file): void
    {
        $name = basename($file);
        $key = (string) preg_replace('/\.json$/', '', $name);
        $operation = Operations::matchPath('/'.str_replace('.', '/', explode('@', $key, 2)[0]));
        self::assertInstanceOf(Operation::class, $operation, "{$name} names no operation");

        $decoded = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        $body = $decoded instanceof \stdClass && isset($decoded->status, $decoded->body) ? $decoded->body : $decoded;
        $status = $decoded instanceof \stdClass && isset($decoded->status, $decoded->body) && is_int($decoded->status) ? $decoded->status : 200;

        $contract = self::operations()[$operation->id] ?? null;
        self::assertNotNull($contract, "{$operation->id} is not in the document");
        $responses = self::arr($contract['operation']['responses'] ?? null);
        $response = self::resolve($responses[$status] ?? $responses[(string) $status] ?? null);
        self::assertNotSame([], $response, "{$operation->id} declares no {$status} response");
        $media = array_key_first(self::arr($response['content'] ?? null));
        self::assertIsString($media, "{$operation->id} declares no body for {$status}");
        $pointer = '/paths/'.str_replace(['~', '/'], ['~0', '~1'], $contract['path']).'/'.strtolower($contract['method']).'/responses/'.$status.'/content/'.str_replace(['~', '/'], ['~0', '~1'], $media).'/schema';

        $errors = self::validate($body, $pointer);
        self::assertSame([], $errors, "{$name} does not match the {$status} response of {$operation->id}");
    }

    private static ?Validator $validator = null;

    /** @return list<string> */
    private static function validate(mixed $data, string $pointer): array
    {
        $base = 'https://openapi.furni.test/openapi.json';
        if (self::$validator === null) {
            self::$validator = new Validator();
            self::$validator->setMaxErrors(5);
            self::$validator->parser()->setOption('defaultDraft', '2020-12');
            $raw = json_decode((string) json_encode(self::document()), false, 512, JSON_THROW_ON_ERROR);
            self::assertIsObject($raw);
            self::$validator->resolver()?->registerRaw($raw, $base);
        }
        $uri = $base.'#'.str_replace(['%', '{', '}', ' '], ['%25', '%7B', '%7D', '%20'], $pointer);
        $error = self::$validator->uriValidation($data, $uri);
        if ($error === null) {
            return [];
        }
        $out = [];
        foreach ((new \Opis\JsonSchema\Errors\ErrorFormatter())->format($error, true) as $path => $messages) {
            foreach ((array) $messages as $message) {
                $out[] = ($path === '' ? '/' : $path).': '.(is_string($message) ? $message : (string) json_encode($message));
            }
        }

        return $out;
    }
}
