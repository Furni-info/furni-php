<?php

declare(strict_types=1);

namespace Furni\Tests\Support;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;

/**
 * Builds docs/reference/METHODS.md from the SDK's classes: for every resource family, each public
 * method with its parameters, its return type and the exceptions its docblock declares, and the map
 * from the API's error slugs to exception classes. Generated, so it cannot drift:
 * `tools/generate-model-reference.php` writes it, and MethodReferenceTest fails when it is stale.
 */
final class MethodReference
{
    /** Single files and directories under `src/` that make up the method surface. */
    private const ENTRY = ['Client.php', 'HotelContext.php', 'Furni.php'];

    private const DIRECTORIES = ['Resources', 'Query', 'Render', 'Feeds', 'Erasures', 'Events'];

    public static function markdown(string $root): string
    {
        $out = "# Method reference\n\n"
            ."Generated from the SDK's classes by `tools/generate-model-reference.php`; do not edit by hand.\n"
            ."Each family lists the public methods of its classes: parameters, return type, and the\n"
            ."exceptions the method's docblock declares. A method with no `Throws` line can still raise the\n"
            ."errors under \"Errors\" below, because any request can fail. Start from `Client` (`\$client->...`)\n"
            ."and follow the return types; the fields of the results are in [MODELS.md](MODELS.md).\n";
        $families = [];
        foreach (self::classes($root) as $class) {
            $families[self::family($class)][] = $class;
        }
        uksort($families, static fn(string $a, string $b): int => [$a !== 'Client', $a] <=> [$b !== 'Client', $b]);
        foreach ($families as $family => $classes) {
            $out .= "\n## {$family}\n";
            foreach ($classes as $class) {
                $out .= self::section($class);
            }
        }

        return $out.self::errors($root).self::namespaces($root).self::enums($root);
    }

    /** @return list<ReflectionClass<object>> */
    private static function classes(string $root): array
    {
        $files = [];
        foreach (self::ENTRY as $file) {
            $files[] = "{$root}/src/{$file}";
        }
        foreach (self::DIRECTORIES as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/src/{$dir}", \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        $out = [];
        foreach ($files as $path) {
            $name = 'Furni\\'.str_replace('/', '\\', substr($path, strlen("{$root}/src/"), -4));
            if (! class_exists($name) && ! trait_exists($name)) {
                continue;
            }
            $class = new ReflectionClass($name);
            if (str_contains((string) $class->getDocComment(), '@internal') || $class->isEnum()) {
                continue;
            }
            if (self::methods($class) !== []) {
                $out[$name] = $class;
            }
        }
        ksort($out);

        return array_values($out);
    }

    /** @param ReflectionClass<object> $class */
    private static function family(ReflectionClass $class): string
    {
        $parts = explode('\\', $class->getName());
        if (count($parts) === 2) {
            return 'Client';
        }

        return match ($parts[1]) {
            'Resources' => (string) preg_replace('/Resource$/', '', $parts[2]),
            'Query' => count($parts) > 3 ? $parts[2] : 'Query base classes',
            default => $parts[1],
        };
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return list<ReflectionMethod> declared by this class or its traits, by name
     */
    private static function methods(ReflectionClass $class): array
    {
        $out = [];
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $own = $method->getDeclaringClass()->getName() === $class->getName();
            if (! $own || str_starts_with($method->getName(), '__') || str_contains((string) $method->getDocComment(), '@internal')) {
                continue;
            }
            $out[] = $method;
        }
        usort($out, static fn(ReflectionMethod $x, ReflectionMethod $y): int => strcmp($x->getName(), $y->getName()));

        return $out;
    }

    /** @param ReflectionClass<object> $class */
    private static function section(ReflectionClass $class): string
    {
        $out = "\n### {$class->getShortName()}\n\n";
        $summary = self::summary((string) $class->getDocComment());
        if ($summary !== '') {
            $out .= "{$summary}\n\n";
        }
        $since = self::since((string) $class->getDocComment());
        if ($since !== null) {
            $out .= "**Since {$since}.**\n\n";
        }
        $parent = $class->getParentClass();
        if ($parent !== false && $parent->getName() !== $class->getName() && str_starts_with($parent->getName(), 'Furni\\')) {
            $out .= "Also has the methods of `{$parent->getShortName()}`.\n\n";
        }
        foreach (self::methods($class) as $method) {
            $out .= self::method($method, $class);
        }

        return $out;
    }

    /** @param ReflectionClass<object> $class */
    private static function method(ReflectionMethod $method, ReflectionClass $class): string
    {
        $doc = (string) $method->getDocComment();
        $declared = self::tags($doc, 'param');
        $args = implode(', ', array_map(static function (ReflectionParameter $p) use ($class, $declared): string {
            $type = $declared[$p->getName()] ?? self::type($p->getType(), $class);

            return trim(($p->isVariadic() ? $type.' ...' : $type).' $'.$p->getName().self::default($p));
        }, $method->getParameters()));
        $returns = self::tags($doc, 'return')[''] ?? self::type($method->getReturnType(), $class);
        $throws = array_map(static fn(string $t): string => '`'.self::short($t).'`', self::tags($doc, 'throws', true));
        $summary = self::summary($doc);
        $since = self::since($doc) ?? self::since((string) $class->getDocComment());

        return sprintf(
            "- `%s%s(%s): %s`%s%s%s\n",
            $method->isStatic() ? 'static ' : '',
            $method->getName(),
            $args,
            $returns,
            $summary === '' ? '' : " — {$summary}",
            $throws === [] ? '' : ' Throws: '.implode(', ', array_unique($throws)).'.',
            $since === null ? '' : " **Since {$since}.**",
        );
    }

    /** The release a docblock says an addition first shipped in (`@since`), when it says. */
    private static function since(string $doc): ?string
    {
        return preg_match('/@since\s+(\S+)/', $doc, $m) === 1 ? $m[1] : null;
    }

    private static function errors(string $root): string
    {
        return "\n## Errors\n\n"
            ."Every exception extends `Furni\\Exceptions\\FurniException`. An error response becomes a\n"
            ."`FurniApiException` (message, `status()`, `slug()`, `problem()`, `response()`); the problem's\n"
            ."`slug` picks the class, and when the slug is not known the HTTP status does. Catch the specific\n"
            ."class, or `FurniApiException` for any API answer. All in namespace `Furni\\Exceptions`.\n\n"
            .ErrorTable::markdown($root);
    }

    /** Which namespace each public class lives in, so a `use` line is never a guess. */
    private static function namespaces(string $root): string
    {
        $byNamespace = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/src", \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $name = 'Furni\\'.str_replace('/', '\\', substr($file->getPathname(), strlen("{$root}/src/"), -4));
            if (! class_exists($name) && ! interface_exists($name) && ! trait_exists($name) && ! enum_exists($name)) {
                continue;
            }
            $class = new ReflectionClass($name);
            if (! str_contains((string) $class->getDocComment(), '@internal') && ! $class->isTrait()) {
                $byNamespace[$class->getNamespaceName()][] = $class->getShortName();
            }
        }
        ksort($byNamespace);
        $out = "\n## Namespaces\n\nThe namespace to `use` for each public class, enum and interface. `Furni\\Furni`, `Furni\\Hotel` and `Furni\\FurniSort` (with the other sort enums) are in the root namespace; `PriceState` is in `Furni\\Enums`.\n\n";
        foreach ($byNamespace as $namespace => $names) {
            sort($names);
            $out .= "- `{$namespace}`: ".implode(', ', array_map(static fn(string $n): string => "`{$n}`", $names))."\n";
        }

        return $out;
    }

    /** Every enum's cases and backing values, so a value is never a guess. */
    private static function enums(string $root): string
    {
        $enums = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/src", \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $name = 'Furni\\'.str_replace('/', '\\', substr($file->getPathname(), strlen("{$root}/src/"), -4));
            if (! enum_exists($name)) {
                continue;
            }
            $class = new \ReflectionEnum($name);
            if (! str_contains((string) $class->getDocComment(), '@internal')) {
                $enums[] = $class;
            }
        }

        return self::enumSection($enums);
    }

    /**
     * The enum section for these enums, whatever order they were found in: sorted by short name, then by full name,
     * and an enum whose short name another one shares (`Gender`) says its namespace.
     *
     * @param list<\ReflectionEnum<\UnitEnum>> $enums
     */
    public static function enumSection(array $enums): string
    {
        usort($enums, static fn(\ReflectionEnum $a, \ReflectionEnum $b): int => [$a->getShortName(), $a->getName()] <=> [$b->getShortName(), $b->getName()]);
        $shorts = array_count_values(array_map(static fn(\ReflectionEnum $e): string => $e->getShortName(), $enums));
        $out = "\n## Enums\n\nEvery public enum with its cases. `Case = 'value'` is the backing value (what the API sends, and what\n`from()` and `tryFrom()` take); an enum with no value is listed by case name only. Response-side enums also have an `Unrecognized` case (the SDK's\nstand-in for a value it does not know yet; it is never sent and is left out of the lists below): loop over\n`Hotel::known()` or `SomeEnum::known()`, never `cases()`, to build a picker or a table. Namespaces are above.\n\n";
        foreach ($enums as $class) {
            $cases = array_map(static fn(\ReflectionEnumUnitCase $c): string => $c instanceof \ReflectionEnumBackedCase ? sprintf('`%s = %s`', $c->getName(), var_export($c->getBackingValue(), true)) : "`{$c->getName()}`", array_filter($class->getCases(), static fn(\ReflectionEnumUnitCase $c): bool => $c->getName() !== 'Unrecognized'));
            $label = ($shorts[$class->getShortName()] ?? 1) > 1 ? "`{$class->getShortName()}` (`{$class->getNamespaceName()}`)" : "`{$class->getShortName()}`";
            $out .= "- {$label}: ".implode(', ', $cases)."\n";
        }

        return $out;
    }

    /**
     * Docblock tags of one kind. `param` is keyed by variable name, `return` by '', `throws` is a list.
     *
     * @return array<string, string>|list<string>
     */
    private static function tags(string $doc, string $tag, bool $list = false): array
    {
        $text = (string) preg_replace('#^\s*\* ?#m', '', $doc);
        $out = [];
        if ($tag === 'throws') {
            preg_match_all('/@throws\s+(\S+)/', $text, $m);

            return $m[1];
        }
        preg_match_all('/^@'.$tag.'\s+(.*)$/m', $text, $lines);
        foreach ($lines[1] as $line) {
            $type = self::typeToken($line, $rest);
            if ($tag === 'return') {
                $out[''] ??= self::short($type);
            } elseif (preg_match('/^(?:\.\.\.)?\$(\w+)/', ltrim($rest), $name) === 1) {
                $out[$name[1]] = self::short($type);
            }
        }

        return $out;
    }

    /** The type at the start of a tag's text: it may hold spaces inside `<>` and `()`, and after a `:`. */
    private static function typeToken(string $line, ?string &$rest = null): string
    {
        $depth = 0;
        $length = strlen($line);
        for ($i = 0; $i < $length; ++$i) {
            $c = $line[$i];
            $depth += match ($c) {
                '<', '(', '{', '[' => 1,
                '>', ')', '}', ']' => -1,
                default => 0,
            };
            if ($c === ' ' && $depth <= 0 && ! in_array(rtrim(substr($line, 0, $i))[-1] ?? '', [':', '|', ',', '&'], true)) {
                break;
            }
        }
        $rest = substr($line, $i);

        return trim(substr($line, 0, $i));
    }

    /** @param ReflectionClass<object> $class */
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

    private static function default(ReflectionParameter $p): string
    {
        if (! $p->isDefaultValueAvailable()) {
            return '';
        }
        $constant = $p->isDefaultValueConstant() ? $p->getDefaultValueConstantName() : null;
        if ($constant !== null) {
            return ' = '.self::short($constant);
        }
        $value = $p->getDefaultValue();

        return ' = '.match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => $value === [] ? '[]' : '[…]',
            is_object($value) => $value instanceof \UnitEnum ? self::short($value::class).'::'.$value->name : 'new '.self::short($value::class).'()',
            default => var_export($value, true),
        };
    }

    private static function short(string $type): string
    {
        return (string) preg_replace('/(?:\\\\?[A-Za-z_]\w*\\\\)+(\w+)/', '$1', $type);
    }

    /** The first paragraph of a docblock, on one line; `@` tags dropped. */
    private static function summary(string $doc): string
    {
        $text = trim((string) preg_replace(['#^/\*\*|\*/$#', '#^\s*\* ?#m'], '', $doc));
        $paragraph = explode("\n\n", $text, 2)[0];
        if (str_starts_with(ltrim($paragraph), '@')) {
            return '';
        }
        $paragraph = (string) preg_replace('/\n@.*/s', '', $paragraph);
        $paragraph = (string) preg_replace('/```.*$/s', '', $paragraph);
        $paragraph = (string) preg_replace('/\{@(?:see|link)\s+\\\\?(?:[\w\\\\]*\\\\)?([^}\s]+)[^}]*\}/', '`$1`', $paragraph);

        return trim(str_replace(['|', "\n"], ['\|', ' '], $paragraph));
    }
}
