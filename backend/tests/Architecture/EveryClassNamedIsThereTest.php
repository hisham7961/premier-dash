<?php

declare(strict_types=1);

namespace Tests\Architecture;

use FilesystemIterator;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every class the code names is there.
 *
 * A name written without its import means a class beside its own file, and nothing says that there is none
 * until the line runs: in a job at night, or on the one path nobody walks. Two branches that are each
 * whole can lose an import between them when they are joined.
 */
final class EveryClassNamedIsThereTest extends TestCase
{
    /** What runs. A test that names a class which is not there fails by itself. */
    private const CODE = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'routes'];

    #[Test]
    public function every_class_the_code_names_is_there(): void
    {
        $missing = [];

        foreach (self::CODE as $at) {
            foreach (self::filesOf(dirname(__DIR__, 2).'/'.$at) as $file) {
                foreach (self::named((string) file_get_contents($file)) as $class => $line) {
                    if (! self::isThere($class)) {
                        $missing[] = Str::after($file, dirname(__DIR__, 2).'/').':'.$line.' '.$class;
                    }
                }
            }
        }

        self::assertSame([], $missing, 'There is no such class. Import the one that is meant.');
    }

    #[Test]
    #[DataProvider('waysOfNamingOne')]
    public function the_check_reads_every_way_of_naming_one(string $code): void
    {
        self::assertArrayHasKey('Somewhere\Missing', self::named('<?php namespace Somewhere; '.$code), $code);
    }

    /** @return array<string, array{string}> */
    public static function waysOfNamingOne(): array
    {
        return [
            'made' => ['new Missing;'],
            'asked for something' => ['Missing::of(1);'],
            'a constant of it' => ['$at = Missing::PLACE;'],
            'its name' => ['$is = Missing::class;'],
            'a property of it' => ['$all = Missing::$all;'],
            'what something is' => ['$is = $one instanceof Missing;'],
            'caught' => ['try { go(); } catch (\RuntimeException|Missing $e) {}'],
            'taken' => ['function go(?Missing $one) {}'],
            'answered' => ['$go = fn (): int|Missing => 1;'],
            'kept' => ['class One { private Missing $one; }'],
            'extended' => ['class One extends Missing {}'],
            'promised' => ['enum One: string implements Missing {}'],
            'used' => ['class One { use Missing; }'],
            'an attribute' => ['#[Missing] class One {}'],
        ];
    }

    #[Test]
    public function an_imported_name_and_one_that_is_no_class_are_read_as_what_they_are(): void
    {
        self::assertSame(
            ['Elsewhere\Present'],
            array_keys(self::named('<?php namespace Somewhere; use Elsewhere\Present as Here; new Here; strlen(PHP_EOL); static fn (): self => new static;')),
        );
    }

    private static function isThere(string $class): bool
    {
        return class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);
    }

    /** @return array<string, int> the classes a file names by their whole names, each with the first line it stands on */
    private static function named(string $code): array
    {
        $file = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($code) ?? []);
        $named = [];

        foreach ((new NodeFinder)->find($file, static fn (Node $node): bool => self::classesIn($node) !== []) as $node) {
            foreach (self::classesIn($node) as $name) {
                $named[$name->toString()] ??= $name->getStartLine();
            }
        }

        return $named;
    }

    /** @return list<Name> the names of classes that stand in this node itself */
    private static function classesIn(Node $node): array
    {
        $names = match (true) {
            $node instanceof Expr\New_, $node instanceof Expr\StaticCall, $node instanceof Expr\StaticPropertyFetch,
            $node instanceof Expr\ClassConstFetch, $node instanceof Expr\Instanceof_ => [$node->class],
            $node instanceof Stmt\Catch_ => $node->types,
            $node instanceof Node\Param, $node instanceof Stmt\Property, $node instanceof Stmt\ClassConst => self::ofType($node->type),
            $node instanceof Node\FunctionLike => self::ofType($node->getReturnType()),
            $node instanceof Stmt\Class_ => [$node->extends, ...$node->implements],
            $node instanceof Stmt\Interface_ => $node->extends,
            $node instanceof Stmt\Enum_ => $node->implements,
            $node instanceof Stmt\TraitUse => $node->traits,
            $node instanceof Node\Attribute => [$node->name],
            default => [],
        };

        return array_values(array_filter($names, static fn (?Node $name): bool => $name instanceof Name && ! $name->isSpecialClassName()));
    }

    /** @return list<Node> */
    private static function ofType(?Node $type): array
    {
        return match (true) {
            $type instanceof Node\NullableType => [$type->type],
            $type instanceof Node\UnionType, $type instanceof Node\IntersectionType => array_merge(...array_map(self::ofType(...), $type->types)),
            $type instanceof Name => [$type],
            default => [],
        };
    }

    /** @return iterable<string> */
    private static function filesOf(string $path): iterable
    {
        if (is_file($path)) {
            yield $path;

            return;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
