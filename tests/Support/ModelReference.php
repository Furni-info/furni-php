<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;

/**
 * Builds docs/reference/MODELS.md from the models themselves: every public data class under
 * `src/Data`, `src/Meta` and `src/Results`, its fields (public properties, with the docblock text
 * and the precise list/array types) and its reading methods. Generated, so it cannot drift:
 * `tools/generate-model-reference.php` writes it, and ModelReferenceTest fails when it is stale.
 */
final class ModelReference
{
    private const ROOTS = ['Data', 'Meta', 'Results'];

    /** Methods every result or model has; documented once in the header, not per class. */
    private const COMMON = ['raw', 'meta', 'response', 'execution', 'answeredLive', 'fromReader', 'fromPages', 'getIterator', 'count', 'offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset', 'toArray', '__construct', '__get', '__isset', '__serialize', '__unserialize'];

    public static function markdown(string $root): string
    {
        $out = "# Model and field reference\n\n"
            ."Generated from the SDK's classes by `tools/generate-model-reference.php`; do not edit by hand.\n"
            ."Every field below is a public, read-only property. A `?` type is nullable: null always has a\n"
            ."stated meaning (not collected, not published, unknown), never zero.\n\n"
            ."Every result (`Result`) also has `meta()` (freshness, availability, provenance…), `response()`,\n"
            ."`execution()` and `answeredLive()`; most models have `raw()`, the fields exactly as received.\n";
        foreach (self::ROOTS as $dir) {
            $classes = self::classes($root, $dir);
            $byNamespace = [];
            foreach ($classes as $class) {
                $byNamespace[$class->getNamespaceName()][] = $class;
            }
            ksort($byNamespace);
            foreach ($byNamespace as $namespace => $members) {
                $out .= "\n## `{$namespace}`\n";
                foreach ($members as $class) {
                    $out .= self::section($class);
                }
            }
        }

        return $out;
    }

    /** @return list<ReflectionClass<object>> public, non-internal, concrete classes, by name */
    private static function classes(string $root, string $dir): array
    {
        $out = [];
        $base = "{$root}/src/{$dir}";
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen("{$root}/src/"), -4);
            $name = 'Furni\\'.str_replace('/', '\\', $relative);
            if (! class_exists($name)) {
                continue;
            }
            $class = new ReflectionClass($name);
            if ($class->isAbstract() || $class->isInterface() || str_contains((string) $class->getDocComment(), '@internal')) {
                continue;
            }
            $out[$name] = $class;
        }
        ksort($out);

        return array_values($out);
    }

    /** @param ReflectionClass<object> $class */
    private static function section(ReflectionClass $class): string
    {
        $out = "\n### {$class->getShortName()}\n\n";
        $summary = self::summary((string) $class->getDocComment());
        if ($summary !== '') {
            $out .= "{$summary}\n\n";
        }
        if (preg_match('/@since\s+(\S+)/', (string) $class->getDocComment(), $since) === 1) {
            $out .= "Since {$since[1]}.\n\n";
        }
        $params = self::paramTypes($class);
        $rows = [];
        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }
            $type = $params[$property->getName()] ?? self::type($property->getType(), $class);
            $rows[] = sprintf('| `%s` | `%s` | %s |', $property->getName(), str_replace('|', '\|', $type), self::summary((string) $property->getDocComment()));
        }
        if ($rows !== []) {
            $out .= "| field | type | |\n|---|---|---|\n".implode("\n", $rows)."\n";
        }
        $methods = [];
        // By name: reflection lists inherited methods in an order that differs between PHP versions.
        $public = $class->getMethods(ReflectionMethod::IS_PUBLIC);
        usort($public, static fn(ReflectionMethod $x, ReflectionMethod $y): int => strcmp($x->getName(), $y->getName()));
        foreach ($public as $method) {
            if ($method->isStatic() || in_array($method->getName(), self::COMMON, true) || $method->getNumberOfRequiredParameters() > 1 || str_contains((string) $method->getDocComment(), '@internal')) {
                continue;
            }
            $args = implode(', ', array_map(static fn(\ReflectionParameter $p): string => self::type($p->getType(), $class).' $'.$p->getName(), $method->getParameters()));
            $methods[] = sprintf('- `%s(%s): %s`%s', $method->getName(), $args, self::type($method->getReturnType(), $class), ($s = self::summary((string) $method->getDocComment())) === '' ? '' : " — {$s}");
        }
        if ($methods !== []) {
            $out .= ($rows === [] ? '' : "\n").implode("\n", $methods)."\n";
        }

        return $out;
    }

    /**
     * The precise types of promoted properties, from the constructor's `@param` tags (`list<Ref>`).
     *
     * @param ReflectionClass<object> $class
     *
     * @return array<string, string>
     */
    private static function paramTypes(ReflectionClass $class): array
    {
        $doc = (string) $class->getConstructor()?->getDocComment();
        preg_match_all('/@param\s+(\S+)\s+\$(\w+)/', $doc, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $type, $name]) {
            $out[$name] = self::short($type);
        }

        return $out;
    }

    /**
     * A type as written for readers: short class names, and `self`/`static` as the declaring class
     * (PHP versions differ in whether reflection resolves them).
     *
     * @param ReflectionClass<object> $class
     */
    private static function type(?ReflectionType $type, ReflectionClass $class): string
    {
        if ($type === null) {
            return 'mixed';
        }
        $text = $type instanceof ReflectionNamedType
            ? ($type->allowsNull() && $type->getName() !== 'mixed' && $type->getName() !== 'null' ? '?' : '').self::short($type->getName())
            : self::short((string) $type);

        return (string) preg_replace('/\b(?:self|static)\b/', $class->getShortName(), $text);
    }

    private static function short(string $type): string
    {
        return (string) preg_replace('/(?:\\\\?[A-Za-z_]\w*\\\\)+(\w+)/', '$1', $type);
    }

    /** The first sentence-paragraph of a docblock, on one line; `@` tags dropped. */
    private static function summary(string $doc): string
    {
        $text = trim((string) preg_replace(['#^/\*\*|\*/$#', '#^\s*\* ?#m'], '', $doc));
        $paragraph = explode("\n\n", $text, 2)[0];
        if (str_starts_with(ltrim($paragraph), '@')) {
            return '';
        }
        $paragraph = (string) preg_replace('/\n@.*/s', '', $paragraph);

        return trim(str_replace(['|', "\n"], ['\|', ' '], $paragraph));
    }
}
