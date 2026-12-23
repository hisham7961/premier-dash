<?php

declare(strict_types=1);

namespace Tests\Architecture;

use FilesystemIterator;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionFunction;

/**
 * Every name a function reads was given a value somewhere in it, and `$this` is asked for where there is one.
 *
 * PHP says neither until the line runs, and then the page is gone. Two branches that are each whole can leave
 * it behind when they are joined: that is how the sales page and the linking of a paper once answered every
 * request with an error, while `php -l` found each file in order.
 */
final class EveryNameHasAValueTest extends TestCase
{
    private const CODE = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'routes', '../tools'];

    /** What PHP itself puts there. */
    private const THERE = ['GLOBALS', '_SERVER', '_ENV', '_GET', '_POST', '_COOKIE', '_FILES', '_REQUEST', '_SESSION', 'argv', 'argc'];

    /** After one of these nobody can say which names there are. */
    private const NAMED_WHILE_RUNNING = ['extract', 'compact', 'get_defined_vars'];

    /** Runs a closure inside another object, whose `$this` it then has. */
    private const RUN_ELSEWHERE = ['call', 'bind', 'bindto'];

    #[Test]
    public function every_name_a_function_reads_was_given_a_value(): void
    {
        $found = [];

        foreach (self::CODE as $at) {
            foreach (self::filesOf(dirname(__DIR__, 2).'/'.$at) as $file) {
                foreach (self::withoutAValue((string) file_get_contents($file)) as $line => $name) {
                    $found[] = Str::after($file, dirname(__DIR__, 2).'/').':'.$line.' $'.$name;
                }
            }
        }

        self::assertSame([], $found, 'Nothing in this function gives it a value. Pass it, take it with `use`, or drop what reads it.');
    }

    #[Test]
    #[DataProvider('whatBreaks')]
    public function the_check_sees_what_a_request_would_break_on(string $code): void
    {
        self::assertSame(['gone'], array_values(self::withoutAValue('<?php '.$code)), $code);
    }

    /** @return array<string, array{string}> */
    public static function whatBreaks(): array
    {
        return [
            'nobody gave it one' => ['function go() { return $gone; }'],
            'a closure that did not take it' => ['function go($gone) { return function () { return $gone; }; }'],
            'a closure that takes what is not there' => ['function go() { return function () use ($gone) { return 1; }; }'],
            'a short function, and it is not around it either' => ['function go() { return fn () => $gone; }'],
            'in a method, handed on' => ['class One { function go() { return self::of($gone); } }'],
            'in a sentence' => ['function go() { return "to {$gone}"; }'],
            'something is asked of it' => ['function go() { return $gone->at; }'],
            'added to before it was anything' => ['function go() { $gone .= "a"; }'],
            'outside of every function' => ['return ["at" => $gone];'],
        ];
    }

    #[Test]
    #[DataProvider('whatHolds')]
    public function what_has_a_value_is_left_alone(string $code): void
    {
        self::assertSame([], self::withoutAValue('<?php '.$code), $code);
    }

    /** @return array<string, array{string}> */
    public static function whatHolds(): array
    {
        return [
            'passed' => ['function go($a, ...$b) { return [$a, $b]; }'],
            'given one' => ['function go() { $a = 1; [$b, [$c]] = one(); ["d" => $d] = two(); return [$a, $b, $c, $d]; }'],
            'given one while it is asked' => ['function go() { return ($a = one()) === null ? 1 : $a; }'],
            'gone through' => ['function go($all) { foreach ($all as $k => [$a, $b]) { yield $k => $a + $b; } }'],
            'caught' => ['function go() { try { one(); } catch (Exception $e) { throw $e; } }'],
            'filled by what is called' => ['function go($a) { preg_match("/a/", $a, $found); return $found; }'],
            'grown piece by piece' => ['function go() { $a[] = 1; $b["c"]["d"] = 2; $e ??= 3; return [$a, $b, $e]; }'],
            'only asked whether it is there' => ['function go() { return isset($a) || empty($b) || ($c ?? null); }'],
            'taken by a closure' => ['function go($a) { $go = function () use ($a, &$b) { $b = $a; }; $go(); return $b; }'],
            'seen by a short function' => ['function go($a) { return fn ($b) => fn ($c) => $a + $b + $c; }'],
            'kept from one time to the next' => ['function go() { static $a = 0; global $b; return $a + $b; }'],
            'a class inside of it' => ['function go() { return new class { function of() { return $this->a; } }; }'],
            'a method and a closure in it' => ['class One { function go() { return function () { return $this; }; } }'],
            'named while it runs' => ['function go($a) { extract($a); return $b; }'],
            'given to what runs it later' => ['later(function () { return $this->a; });'],
        ];
    }

    #[Test]
    public function a_static_function_has_no_this_unless_it_is_run_in_another_object(): void
    {
        self::assertSame(['this'], array_values(self::withoutAValue('<?php class One { static function go() { return $this->a; } }')));
        self::assertSame(['this'], array_values(self::withoutAValue('<?php class One { function go() { return static fn () => $this->a; } }')));
        self::assertSame([], self::withoutAValue('<?php class One { static function go($a) { return (function () { return $this->a; })->call($a); } }'));
        self::assertSame([], self::withoutAValue('<?php class One { static function go($a) { return Closure::bind(fn () => $this->a, $a, One::class); } }'));
    }

    /** @return array<int, string> the names nobody gave a value, by the line each is read on */
    private static function withoutAValue(string $code): array
    {
        $file = (new ParserFactory)->createForHostVersion()->parse($code) ?? [];
        // A closure of a settings or an address file is given to somebody who runs it in an object of theirs.
        $found = self::readIn($file, self::given(self::partsOf($file)) + ['this' => true]);

        foreach ((new NodeFinder)->findInstanceOf($file, Stmt\Function_::class) as $function) {
            $found += self::readInFunction($function, []);
        }

        foreach ((new NodeFinder)->findInstanceOf($file, Stmt\ClassLike::class) as $class) {
            foreach ($class->getMethods() as $method) {
                $found += self::readInFunction($method, $method->isStatic() ? [] : ['this' => true]);
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * @param  array<string, true>  $there  what it has besides its own parameters
     * @return array<int, string>
     */
    private static function readInFunction(Node\FunctionLike $function, array $there): array
    {
        $body = $function->getStmts() ?? [];
        $parts = self::partsOf($body);

        foreach ($parts as $part) {
            if (($part instanceof Expr\Variable && ! is_string($part->name))
                || ($part instanceof Expr\FuncCall && $part->name instanceof Node\Name && in_array($part->name->toLowerString(), self::NAMED_WHILE_RUNNING, true))) {
                return [];
            }
        }

        return self::readIn($body, $there + self::parametersOf($function) + self::given($parts));
    }

    /**
     * @param  mixed  $at  a node, a list of them, or anything else a node may hold
     * @param  array<string, true>  $there
     * @return array<int, string>
     */
    private static function readIn(mixed $at, array $there): array
    {
        if (is_array($at)) {
            $found = [];

            foreach ($at as $one) {
                $found += self::readIn($one, $there);
            }

            return $found;
        }

        $its = $at instanceof Expr\Closure || $at instanceof Expr\ArrowFunction ? ($at->static ? [] : array_intersect_key($there, ['this' => true])) : [];

        return match (true) {
            ! $at instanceof Node, $at instanceof Stmt\ClassLike, $at instanceof Stmt\Function_,
            $at instanceof Expr\Isset_, $at instanceof Expr\Empty_ => [],
            $at instanceof Expr\Variable => is_string($at->name) && ! isset($there[$at->name]) && ! in_array($at->name, self::THERE, true)
                ? [$at->getStartLine() => $at->name] : [],
            $at instanceof Expr\Closure => self::readIn(array_map(static fn (Node\ClosureUse $one): Expr\Variable => $one->var, $at->uses), $there)
                + self::readInFunction($at, $its + self::named(array_map(static fn (Node\ClosureUse $one): Expr\Variable => $one->var, $at->uses))),
            // It sees what is around it.
            $at instanceof Expr\ArrowFunction => self::readIn($at->expr, $its + array_diff_key($there, ['this' => true]) + self::parametersOf($at) + self::given(self::partsOf($at->expr))),
            // What is asked for on the left of it may be missing.
            $at instanceof Expr\BinaryOp\Coalesce => self::readIn($at->right, $there),
            default => self::readIn(self::heldBy($at), $there + (self::runsElsewhere($at) ? ['this' => true] : [])),
        };
    }

    private static function runsElsewhere(Node $call): bool
    {
        return ($call instanceof Expr\MethodCall || $call instanceof Expr\StaticCall)
            && $call->name instanceof Node\Identifier && in_array($call->name->toLowerString(), self::RUN_ELSEWHERE, true);
    }

    /** @return array<string, true> */
    private static function parametersOf(Node\FunctionLike $function): array
    {
        return self::named(array_map(static fn (Node\Param $one): Node => $one->var, $function->getParams()));
    }

    /**
     * @param  list<Node>  $parts
     * @return array<string, true> the names that one of them gives a value
     */
    private static function given(array $parts): array
    {
        $given = [];

        foreach ($parts as $part) {
            $given += self::named(match (true) {
                $part instanceof Expr\Assign, $part instanceof Expr\AssignRef, $part instanceof Expr\AssignOp\Coalesce, $part instanceof Stmt\Catch_ => [$part->var],
                $part instanceof Stmt\Foreach_ => [$part->keyVar, $part->valueVar],
                $part instanceof Stmt\Global_ => $part->vars,
                $part instanceof Stmt\Static_ => array_map(static fn (Node\StaticVar $one): Expr\Variable => $one->var, $part->vars),
                $part instanceof Expr\Closure => array_map(static fn (Node\ClosureUse $one): ?Expr\Variable => $one->byRef ? $one->var : null, $part->uses),
                $part instanceof Expr\FuncCall && $part->name instanceof Node\Name => self::filledBy($part, $part->name->toString()),
                default => [],
            });
        }

        return $given;
    }

    /** @return list<Expr> where a function of PHP puts a value, as `preg_match` does with what it found */
    private static function filledBy(Expr\FuncCall $call, string $name): array
    {
        $takes = function_exists($name) ? (new ReflectionFunction($name))->getParameters() : [];
        $filled = [];

        foreach ($call->args as $at => $given) {
            if ($given instanceof Node\Arg && (($takes[$at] ?? null)?->isPassedByReference() ?? false)) {
                $filled[] = $given->value;
            }
        }

        return $filled;
    }

    /**
     * @param  array<array-key, Node|null>  $places
     * @return array<string, true> the names that have a value once these were written to
     */
    private static function named(array $places): array
    {
        $names = [];

        foreach ($places as $to) {
            $names += match (true) {
                $to instanceof Expr\Variable && is_string($to->name) => [$to->name => true],
                $to instanceof Expr\ArrayDimFetch => self::named([$to->var]),
                $to instanceof Expr\List_, $to instanceof Expr\Array_ => self::named(array_map(static fn (?Node\ArrayItem $one): ?Expr => $one?->value, $to->items)),
                default => [],
            };
        }

        return $names;
    }

    /**
     * @param  mixed  $at  a node, a list of them, or anything else a node may hold
     * @return list<Node> each node in it, and none that stands in a function or a class inside of it
     */
    private static function partsOf(mixed $at): array
    {
        $parts = [];
        $open = [$at];

        while ($open !== []) {
            $one = array_pop($open);

            if (is_array($one)) {
                array_push($open, ...array_values($one));
            } elseif ($one instanceof Node && ! $one instanceof Stmt\ClassLike && ! $one instanceof Stmt\Function_) {
                $parts[] = $one;

                if (! $one instanceof Expr\Closure && ! $one instanceof Expr\ArrowFunction) {
                    array_push($open, ...self::heldBy($one));
                }
            }
        }

        return $parts;
    }

    /** @return list<mixed> */
    private static function heldBy(Node $node): array
    {
        return array_map(static fn (string $name): mixed => $node->{$name}, $node->getSubNodeNames());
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
