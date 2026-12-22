<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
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

    /**
     * @return list<array{0: int, 1: array<string, Node\Expr>}> the line of each JSON answer that is not a success, with its entries by name
     */
    private static function refusals(string $code): array
    {
        $found = [];
        $calls = (new NodeFinder)->findInstanceOf((new ParserFactory)->createForHostVersion()->parse($code) ?? [], MethodCall::class);

        foreach ($calls as $call) {
            $body = $call->args[0]->value ?? null;
            $status = $call->args[1]->value ?? null;

            if (! $call->name instanceof Identifier || $call->name->name !== 'json' || ! $body instanceof Array_ || $status === null) {
                continue;
            }

            $numbers = array_map(static fn (Int_ $one): int => $one->value, (new NodeFinder)->findInstanceOf([$status], Int_::class));

            if ($numbers !== [] && max($numbers) < 400) {
                continue;
            }

            $entries = [];

            foreach ($body->items as $item) {
                if ($item?->key instanceof String_) {
                    $entries[$item->key->value] = $item->value;
                }
            }

            $found[] = [$call->getStartLine(), $entries];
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
        $translated = $finder->findFirst($message, static fn (Node $node): bool => $node instanceof Node\Expr\FuncCall
            && $node->name instanceof Node\Name && in_array($node->name->toString(), ['__', 'trans', 'trans_choice'], true));
        $words = $finder->findFirst($message, static fn (Node $node): bool => ($node instanceof String_ || $node instanceof Node\InterpolatedStringPart)
            && str_contains(trim($node->value), ' '));

        return $words !== null && $asksTheReader === null && $translated === null;
    }

    /** @return iterable<string, string> */
    private function sources(): iterable
    {
        $root = dirname(__DIR__, 2).'/app/Http';

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                yield substr($file->getPathname(), strlen(dirname($root)) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
