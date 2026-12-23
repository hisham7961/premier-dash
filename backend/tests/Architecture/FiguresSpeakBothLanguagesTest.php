<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Why a figure is missing, and how an estimate was arrived at, is said in both languages.
 *
 * `Metric` falls back on the English sentence where it was given no Arabic one, so that nothing is lost
 * without a word. An Arabic reader then finds an English sentence in the middle of a page: whoever
 * writes the reason writes both.
 */
final class FiguresSpeakBothLanguagesTest extends TestCase
{
    /** @var array<string, array{english: array{int, string}, arabic: array{int, string}}> where each of them takes its sentence, by place and by name */
    private const SENTENCES = [
        'unavailable' => ['english' => [1, 'detail'], 'arabic' => [3, 'detailAr']],
        'estimated' => ['english' => [1, 'basis'], 'arabic' => [3, 'basisAr']],
        'range' => ['english' => [2, 'basis'], 'arabic' => [4, 'basisAr']],
    ];

    #[Test]
    public function a_figure_given_its_reason_in_english_is_given_it_in_arabic(): void
    {
        $alone = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::app(), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                foreach (self::inOneLanguage((string) file_get_contents($file->getPathname())) as $line) {
                    $alone[] = 'app'.substr($file->getPathname(), strlen(self::app())).':'.$line;
                }
            }
        }

        self::assertSame([], $alone, 'Give each of these its Arabic sentence as well.');
    }

    #[Test]
    #[DataProvider('calls')]
    public function the_check_reads_every_way_of_giving_it(string $call, bool $named): void
    {
        self::assertSame($named ? [1] : [], self::inOneLanguage('<?php return '.$call.';'), $call);
    }

    /** @return array<string, array{string, bool}> */
    public static function calls(): array
    {
        return [
            'English alone' => ['Metric::unavailable($why, "Nothing in {$month}.")', true],
            'English alone, by name' => ['Metric::unavailable($why, detail: "Nothing yet.")', true],
            'an Arabic that is null' => ['Metric::estimated($sum, "So far.", [], null)', true],
            'an Arabic that is English' => ['Metric::range($low, $high, "So far.", [], "So far.")', true],
            'hidden behind three dots' => ['Metric::unavailable($why, ...$words)', true],
            'a variable alone' => ['Metric::unavailable($why, $detail)', true],
            'both' => ['Metric::unavailable($why, "Nothing yet.", detailAr: "لا شيء بعد.")', false],
            'both, by place' => ['Metric::range($low, $high, "So far.", $meta, "حتى الآن.")', false],
            'neither' => ['Metric::unavailable($why)', false],
            'a code the clients have words for' => ['Metric::estimated($sum, "current_standard_cost", $meta)', false],
        ];
    }

    /** @return list<int> the lines on which a figure is given its sentence in one language */
    private static function inOneLanguage(string $code): array
    {
        if (! str_contains($code, 'Metric::')) {
            return [];
        }

        $lines = [];
        $calls = (new NodeFinder)->findInstanceOf((new ParserFactory)->createForHostVersion()->parse($code) ?? [], StaticCall::class);

        foreach ($calls as $call) {
            $takes = $call->name instanceof Identifier && $call->class instanceof Name && $call->class->getLast() === 'Metric'
                ? self::SENTENCES[$call->name->name] ?? null
                : null;

            if ($takes === null) {
                continue;
            }

            $english = self::given($call, ...$takes['english']);
            $arabic = self::given($call, ...$takes['arabic']);
            $spread = array_filter($call->args, static fn ($arg): bool => $arg instanceof Arg && $arg->unpack) !== [];

            if ($spread || ($english !== null && ! self::isACode($english) && ($arabic === null || self::isWrittenInEnglish($arabic)))) {
                $lines[] = $call->getStartLine();
            }
        }

        return $lines;
    }

    private static function given(StaticCall $call, int $place, string $name): ?Expr
    {
        foreach ($call->args as $at => $arg) {
            if ($arg instanceof Arg && ($arg->name === null ? $at === $place : $arg->name->name === $name)) {
                return $arg->value instanceof ConstFetch && $arg->value->name->toLowerString() === 'null' ? null : $arg->value;
            }
        }

        return null;
    }

    /** A key of `metric.basis`, which both clients say in the reader's language. */
    private static function isACode(Expr $said): bool
    {
        return $said instanceof String_ && preg_match('/^[a-z][a-z0-9_]*$/', $said->value) === 1;
    }

    /** Spelled out as a sentence, and not a letter of it Arabic. A key or the name of a language is no sentence. */
    private static function isWrittenInEnglish(Expr $said): bool
    {
        $written = array_map(
            static fn (String_|InterpolatedStringPart $part): string => trim($part->value),
            (new NodeFinder)->find([$said], static fn ($node): bool => $node instanceof String_ || $node instanceof InterpolatedStringPart),
        );

        return preg_grep('/\p{Arabic}/u', $written) === [] && preg_grep('/[A-Za-z]{2}.* |.* [A-Za-z]{2}/', $written) !== [];
    }

    private static function app(): string
    {
        return dirname(__DIR__, 2).'/app';
    }
}
