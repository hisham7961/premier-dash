<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Http\Support\Refusal;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClassConstant;
use SplFileInfo;

/**
 * A request that is turned down says why in both languages.
 *
 * Both clients show the Arabic sentence to an Arabic reader and the English one where there is none, so
 * a refusal written in English alone reaches most of the people who use this platform in a language
 * they did not choose. A sentence taken from a language file is already in the reader's own.
 */
final class RefusalsSpeakBothLanguagesTest extends TestCase
{
    /** What a status is where the class of the exception says it. */
    private const STATUS_OF = ['AccessDeniedHttpException' => 403, 'NotFoundHttpException' => 404, 'ServiceUnavailableHttpException' => 503];

    #[Test]
    public function a_refusal_written_out_in_english_has_its_arabic_beside_it(): void
    {
        $alone = [];

        foreach ($this->sources() as $path => $code) {
            foreach (self::refusals($code) as [$line, $entries]) {
                if (self::isWrittenOut($entries['message'] ?? null) && ! isset($entries['message_ar'])) {
                    $alone[] = $path.':'.$line;
                }
            }
        }

        self::assertSame([], $alone, 'Put `message_ar` beside `message` in each of these answers.');
    }

    #[Test]
    public function the_check_sees_a_refusal_in_one_language(): void
    {
        $planted = '<?php return response()->json(["error" => "x", "message" => "Not today, ".$name."."], 422);';
        $said = '<?php return response()->json(["message" => "Not today.", "message_ar" => "ليس اليوم."], 422);';
        $done = '<?php return response()->json(["message" => "Saved here."], $new ? 201 : 200);';

        self::assertTrue(self::isWrittenOut(self::refusals($planted)[0][1]['message']));
        self::assertArrayHasKey('message_ar', self::refusals($said)[0][1]);
        self::assertSame([], self::refusals($done));
    }

    /** What was done is told in an answer as well, and a page may show it as it comes. */
    #[Test]
    public function what_was_done_is_told_in_both_languages(): void
    {
        $alone = [];

        foreach ($this->sources('app') as $path => $code) {
            foreach (self::answers($code) as [$line, $entries]) {
                if (self::isWrittenOut($entries['message'] ?? null) && ! isset($entries['message_ar'])) {
                    $alone[] = $path.':'.$line;
                }
            }
        }

        self::assertSame([], $alone, 'Put `message_ar` beside `message` in each of these answers.');
        self::assertCount(1, self::answers('<?php return response()->json(["message" => "Saved here."], $new ? 201 : 200);'));
    }

    /**
     * A sentence given to `abort` travels alone, so its Arabic is looked up among the words of the platform.
     * One that is put together cannot be looked up: it is thrown as `RefusedInBoth`, with both.
     */
    #[Test]
    public function a_sentence_a_request_is_stopped_with_has_its_arabic(): void
    {
        $arabic = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/ar.json'), true, flags: JSON_THROW_ON_ERROR);
        $alone = [];

        foreach ($this->sources('app') as $path => $code) {
            foreach (self::stops($code) as [$line, $sentence]) {
                if ($sentence === null || ! isset($arabic[$sentence])) {
                    $alone[] = $path.':'.$line.' '.($sentence ?? 'puts its sentence together');
                }
            }
        }

        self::assertSame([], $alone, 'Give each of these its Arabic in lang/ar.json, or throw `RefusedInBoth`.');
    }

    #[Test]
    public function the_check_reads_every_way_of_stopping_a_request(): void
    {
        foreach ([
            'abort(409, "Not today.");' => [[1, 'Not today.']],
            'abort_if($late, 422, "Not "."today.");' => [[1, 'Not today.']],
            'throw new HttpException(409, "Not {$day}.");' => [[1, null]],
            'throw new AccessDeniedHttpException("Not today.");' => [[1, 'Not today.']],
            // The words of these are never shown: the platform says what kind of refusal it is.
            'abort(404, "Unknown thing.");' => [],
            'throw new NotFoundHttpException("Unknown thing.");' => [],
            'abort(503, "down");' => [],
            'abort(403);' => [],
        ] as $code => $found) {
            self::assertSame($found, self::stops('<?php '.$code), $code);
        }
    }

    /**
     * What is wrong with one field of a form stands under that field as it comes, in one language: the one
     * the reader chose. A sentence written where the form is read is in English for all of them.
     */
    #[Test]
    public function what_is_said_of_a_field_is_said_in_the_language_of_the_reader(): void
    {
        $alone = [];

        foreach ($this->sources('app') as $path => $code) {
            foreach (self::saidOfFields($code) as [$line, $sentence]) {
                if (self::isWrittenOut($sentence) && ! self::hasArabicBesideIt($sentence)) {
                    $alone[] = $path.':'.$line;
                }
            }
        }

        self::assertSame([], $alone, 'Take each of these from a language file.');
    }

    #[Test]
    public function the_check_reads_every_way_of_speaking_of_a_field(): void
    {
        foreach ([
            '$validator->errors()->add("scope", "Not that one.");' => 1,
            'throw ValidationException::withMessages(["to" => ["Not that late."], "from" => __("requests.early")]);' => 1,
            'return response()->json(["errors" => ["name" => ["Not that name."]]], 422);' => 1,
            '$validator->errors()->add("scope", __("requests.scope"));' => 0,
            'throw ValidationException::withMessages(["file" => $locale === "ar" ? "ليس هذا الملف." : "Not that file."]);' => 0,
        ] as $code => $alone) {
            $found = array_filter(self::saidOfFields('<?php '.$code), static fn (array $one): bool => self::isWrittenOut($one[1]) && ! self::hasArabicBesideIt($one[1]));

            self::assertCount($alone, $found, $code);
        }
    }

    /** One that has nothing by that name turns the refusal into a fault of the server. */
    #[Test]
    public function what_is_read_of_a_refusal_that_was_caught_is_there(): void
    {
        $missing = [];

        foreach ($this->sources('app') as $path => $code) {
            foreach (self::readOfTheCaught($code) as [$line, $class, $name]) {
                if (class_exists($class) && ! property_exists($class, $name) && ! method_exists($class, '__get')) {
                    $missing[] = $path.':'.$line.' '.$class.' has no `'.$name.'`';
                }
            }
        }

        self::assertSame([], $missing);
        self::assertSame(
            [[1, 'App\\Refused', 'arabic']],
            self::readOfTheCaught('<?php use App\\Refused; function x() { try { y(); } catch (Refused $e) { return $e->arabic; } }'),
        );
    }

    /**
     * @return list<array{0: int, 1: array<string, Node\Expr>}> the line of each JSON answer that is not a success, with its entries by name
     */
    private static function refusals(string $code): array
    {
        return array_values(array_filter(self::answers($code), static function (array $answer): bool {
            if ($answer[2] === null) {
                return false;
            }

            $numbers = array_map(static fn (Int_ $one): int => $one->value, (new NodeFinder)->findInstanceOf([$answer[2]], Int_::class));

            return $numbers === [] || max($numbers) >= 400;
        }));
    }

    /**
     * @return list<array{0: int, 1: array<string, Node\Expr>, 2: Node\Expr|null}> the line of each JSON answer, its entries by name and its status
     */
    private static function answers(string $code): array
    {
        $found = [];
        $calls = (new NodeFinder)->findInstanceOf((new ParserFactory)->createForHostVersion()->parse($code) ?? [], MethodCall::class);

        foreach ($calls as $call) {
            $body = $call->args[0]->value ?? null;

            if (! $call->name instanceof Identifier || $call->name->name !== 'json' || ! $body instanceof Array_) {
                continue;
            }

            $entries = [];

            foreach ($body->items as $item) {
                if ($item?->key instanceof String_) {
                    $entries[$item->key->value] = $item->value;
                }
            }

            $found[] = [$call->getStartLine(), $entries, $call->args[1]->value ?? null];
        }

        return $found;
    }

    /**
     * What a request is stopped with where the words are shown to a reader.
     *
     * @return list<array{0: int, 1: string|null}> the line, and the sentence where it is spelled out whole
     */
    private static function stops(string $code): array
    {
        if (! str_contains($code, 'abort') && ! str_contains($code, 'HttpException')) {
            return [];
        }

        $found = [];
        $calls = (new NodeFinder)->find((new ParserFactory)->createForHostVersion()->parse($code) ?? [], static fn (Node $node): bool => (
            $node instanceof FuncCall && $node->name instanceof Name && in_array($node->name->getLast(), ['abort', 'abort_if', 'abort_unless'], true)
        ) || ($node instanceof New_ && $node->class instanceof Name && str_ends_with($node->class->getLast(), 'HttpException')));

        foreach ($calls as $call) {
            $status = self::STATUS_OF[$call instanceof New_ ? $call->class->getLast() : ''] ?? null;
            $said = null;

            foreach ($call->getArgs() as $at => $arg) {
                $isTheSentence = $arg->value instanceof String_ || $arg->value instanceof Concat || $arg->value instanceof InterpolatedString;
                $status ??= $arg->value instanceof Int_ ? $arg->value->value : null;
                $said ??= $isTheSentence && ($call instanceof New_ || $at > 0) ? $arg->value : null;
            }

            if ($said !== null && ! in_array($status, self::saidByThePlatform(), true)) {
                $found[] = [$call->getStartLine(), self::whole($said)];
            }
        }

        return $found;
    }

    /** @return list<int> the words given with these are left out, and the platform says itself what kind of refusal it is */
    private static function saidByThePlatform(): array
    {
        return [404, ...(new ReflectionClassConstant(Refusal::class, 'NOT_FOR_A_READER'))->getValue()];
    }

    /** @return list<array{0: int, 1: Node\Expr}> the line, and what is said of a field there */
    private static function saidOfFields(string $code): array
    {
        if (! str_contains($code, 'errors') && ! str_contains($code, 'withMessages')) {
            return [];
        }

        $found = [];

        foreach ((new NodeFinder)->find((new ParserFactory)->createForHostVersion()->parse($code) ?? [], static fn (Node $node): bool => $node instanceof MethodCall || $node instanceof StaticCall) as $call) {
            $name = $call->name instanceof Identifier ? $call->name->name : null;
            $given = match (true) {
                $name === 'add' && $call instanceof MethodCall && $call->var instanceof MethodCall && $call->var->name instanceof Identifier && $call->var->name->name === 'errors' => $call->args[1]->value ?? null,
                $name === 'withMessages' => $call->args[0]->value ?? null,
                default => null,
            };

            foreach (self::each($given) as $said) {
                $found[] = [$said->getStartLine(), $said];
            }
        }

        foreach (self::answers($code) as [, $entries]) {
            foreach (self::each($entries['errors'] ?? null) as $said) {
                $found[] = [$said->getStartLine(), $said];
            }
        }

        return $found;
    }

    /** @return list<Node\Expr> each sentence of a list of them, however deep the list goes */
    private static function each(?Node\Expr $given): array
    {
        return match (true) {
            $given === null => [],
            $given instanceof Array_ => array_merge([], ...array_map(static fn ($item): array => self::each($item?->value), $given->items)),
            default => [$given],
        };
    }

    private static function hasArabicBesideIt(Node\Expr $said): bool
    {
        return (new NodeFinder)->findFirst($said, static fn (Node $node): bool => $node instanceof String_ && preg_match('/\p{Arabic}/u', $node->value) === 1) !== null;
    }

    private static function whole(Node\Expr $said): ?string
    {
        if ($said instanceof String_) {
            return $said->value;
        }

        $parts = $said instanceof Concat ? [self::whole($said->left), self::whole($said->right)] : [null];

        return in_array(null, $parts, true) ? null : implode('', $parts);
    }

    /** @return list<array{0: int, 1: string, 2: string}> the line, the class that was caught and the name that is read of it */
    private static function readOfTheCaught(string $code): array
    {
        if (! str_contains($code, 'catch (')) {
            return [];
        }

        $tree = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($code) ?? []);
        $found = [];

        foreach ((new NodeFinder)->findInstanceOf($tree, Catch_::class) as $catch) {
            foreach ((new NodeFinder)->findInstanceOf($catch->stmts, PropertyFetch::class) as $read) {
                if ($read->var instanceof Variable && $read->var->name === $catch->var?->name && $read->name instanceof Identifier) {
                    foreach ($catch->types as $type) {
                        $found[] = [$read->getStartLine(), $type->toString(), $read->name->name];
                    }
                }
            }
        }

        return $found;
    }

    /** A sentence spelled in the source: a word in it, and no language file and no reader's language asked. */
    private static function isWrittenOut(?Node\Expr $message): bool
    {
        if ($message === null) {
            return false;
        }

        $finder = new NodeFinder;
        $asksTheReader = $finder->findFirst($message, static fn (Node $node): bool => $node instanceof MethodCall
            && $node->name instanceof Identifier && $node->name->name === 'getLocale');
        $translated = $finder->findFirst($message, static fn (Node $node): bool => $node instanceof FuncCall
            && $node->name instanceof Name && in_array($node->name->toString(), ['__', 'trans', 'trans_choice'], true));
        $words = $finder->findFirst($message, static fn (Node $node): bool => ($node instanceof String_ || $node instanceof Node\InterpolatedStringPart)
            && str_contains(trim($node->value), ' '));

        return $words !== null && $asksTheReader === null && $translated === null;
    }

    /** @return iterable<string, string> */
    private function sources(string $under = 'app/Http'): iterable
    {
        $root = dirname(__DIR__, 2).'/'.$under;

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                yield substr($file->getPathname(), strlen(dirname($root)) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
