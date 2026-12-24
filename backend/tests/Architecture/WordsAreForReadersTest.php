<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * A sentence of the platform is written for whoever reads it.
 *
 * A file of this repository, a section or a requirement of its specification, a permission by its key,
 * a name between backticks and an arrow in place of a word mean something to whoever wrote them and
 * nothing to anybody else, and a plural in brackets leaves the counting to the reader. What a command
 * prints is for whoever runs the server, and is not read here.
 */
final class WordsAreForReadersTest extends TestCase
{
    /** Names between backticks that belong there: a model is told the fields it may send, an administrator of Odoo what to open. */
    private const MAY_NAME_A_FIELD = ['app/Domain/Ai/', 'app/Domain/Odoo/ServerIdentity.php'];

    /** Codes a form shows because somebody has to type one of that shape. */
    private const TYPED_AS_SHOWN = ['quarterly_vat_return'];

    private const IN_A_SENTENCE = [
        'a file of the repository' => '~\bdocs/|\.md\b~u',
        'a requirement' => '~\b[RSP]\d{1,2}\.\d+\b~u',
        'a name between backticks' => '~`[^`]+`~u',
    ];

    private const ANYWHERE = [
        'a section' => '~§~u',
        'an arrow' => '~[\x{2190}-\x{21FF}]~u',
        'a plural in brackets' => '~[a-z]\((?:s|es|ies)\)~u',
    ];

    #[Test]
    public function no_sentence_holds_what_only_its_writer_understands(): void
    {
        $found = [];

        foreach ([...self::ofTheServer(), ...self::ofTheClients()] as [$where, $said]) {
            foreach (self::outOfPlace($said) as $what) {
                if ($what === 'a name between backticks' && array_any(self::MAY_NAME_A_FIELD, static fn (string $path): bool => str_starts_with($where, $path))) {
                    continue;
                }

                $found[] = $where.' has '.$what.': '.mb_substr((string) preg_replace('/\s+/u', ' ', $said), 0, 120);
            }
        }

        self::assertSame([], $found, 'Say each of these in the words of whoever reads it.');
    }

    /** Read in the dictionaries alone, where nothing but words is kept: the source holds lists of columns as well. */
    #[Test]
    public function no_sentence_of_the_dictionaries_holds_a_code(): void
    {
        $found = [];

        foreach ([...self::ofTheServer(), ...self::ofTheClients()] as [$where, $said]) {
            if (! str_starts_with($where, 'app/') && array_diff(self::codesIn($said), self::TYPED_AS_SHOWN) !== []) {
                $found[] = $where.': '.mb_substr($said, 0, 120);
            }
        }

        self::assertSame([], $found, 'Say what each code stands for.');
        self::assertSame(['missing_exchange_rate'], self::codesIn('It is unavailable with missing_exchange_rate, so nothing is shown.'));
        self::assertSame([], self::codesIn('It is left out, and {left_out} are named under it.'));
    }

    #[Test]
    #[TestWith(['The two differ. See docs/v2/PROFIT.md for how.', ['a file of the repository']])]
    #[TestWith(['This is asked for by R10.17 of the specification.', ['a requirement']])]
    #[TestWith(['The rest is counted under `counts.renewed` for the period.', ['a name between backticks']])]
    #[TestWith(['Whoever opens this needs legal.view and nothing else.', ['a permission by its key']])]
    #[TestWith(['Open it in Administration → Accounts.', ['an arrow']])]
    #[TestWith([' → ', ['an arrow']])]
    #[TestWith(['Asked for in §34.', ['a section']])]
    #[TestWith([' tax line(s) of ', ['a plural in brackets']])]
    #[TestWith(['Companies it can see: 3 (three).', []])]
    #[TestWith(['The dashboard reads the posted entries, and can differ.', []])]
    #[TestWith(['legal.view', []])]
    public function the_check_sees_each_of_them(string $said, array $what): void
    {
        self::assertSame($what, self::outOfPlace($said));
    }

    /** @return list<string> */
    private static function outOfPlace(string $said): array
    {
        $found = array_keys(array_filter(self::ANYWHERE, static fn (string $mark): bool => preg_match($mark, $said) === 1));

        if (! self::isASentence($said)) {
            return $found;
        }

        return [
            ...$found,
            ...array_keys(array_filter(self::IN_A_SENTENCE, static fn (string $mark): bool => preg_match($mark, $said) === 1)),
            ...(preg_match(self::permissionKeys(), $said) === 1 ? ['a permission by its key'] : []),
        ];
    }

    /** @return list<string> */
    private static function codesIn(string $said): array
    {
        return self::isASentence($said) && preg_match_all('/(?<![\w.\/:{])[a-z]+(?:_[a-z0-9]+)+(?![\w}])/', $said, $codes) > 0 ? $codes[0] : [];
    }

    /** A key or an address by itself is none, and is never shown as one. */
    private static function isASentence(string $said): bool
    {
        return (int) preg_match_all('/(?<![\w.\/])\pL{2,}(?![\w\/])/u', $said) >= 4;
    }

    private static function permissionKeys(): string
    {
        static $pattern = null;

        return $pattern ??= '/(?<![\w.\/])(?:'.implode('|', array_map(
            static fn (string $key): string => preg_quote($key, '/'),
            array_filter((new ReflectionClass(Permissions::class))->getConstants(), static fn (mixed $key): bool => is_string($key) && str_contains($key, '.')),
        )).')(?![\w.]*\w)/';
    }

    /** @return list<array{0: string, 1: string}> the file and the line, and what is written there between quotes */
    private static function ofTheServer(): array
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (['app', 'lang'] as $under) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$under, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $path = substr($file->getPathname(), strlen($root) + 1);

                if ($file->getExtension() === 'json') {
                    foreach (json_decode((string) file_get_contents($file->getPathname()), true, flags: JSON_THROW_ON_ERROR) as $english => $said) {
                        array_push($found, [$path, (string) $english], [$path, (string) $said]);
                    }
                }

                if ($file->getExtension() !== 'php' || str_starts_with($path, 'app/Console/')) {
                    continue;
                }

                foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                    if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                        $found[] = [$path.':'.$token[2], $token[0] === T_CONSTANT_ENCAPSED_STRING ? substr($token[1], 1, -1) : $token[1]];
                    }
                }
            }
        }

        return $found;
    }

    /** @return list<array{0: string, 1: string}> the same of the words of the web and of the phone */
    private static function ofTheClients(): array
    {
        $root = dirname(__DIR__, 3);
        $found = [];

        $ofTheStrategy = array_map(static fn (string $file): string => substr($file, strlen($root) + 1), [
            ...(glob($root.'/backend/resources/js/i18n/strategy/*.js') ?: []), ...(glob($root.'/mobile/lib/l10n/strategy/*.dart') ?: []),
        ]);

        foreach (['backend/resources/js/i18n/en.js', 'backend/resources/js/i18n/ar.js', 'mobile/lib/l10n/strings.dart', ...$ofTheStrategy] as $path) {
            $inAComment = false;

            foreach (explode("\n", (string) file_get_contents($root.'/'.$path)) as $number => $line) {
                $line = trim($line);
                $inAComment = $inAComment || str_starts_with($line, '/*');

                if ($inAComment || str_starts_with($line, '//')) {
                    $inAComment = $inAComment && ! str_contains($line, '*/');

                    continue;
                }

                preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/u', $line, $quoted, PREG_SET_ORDER);

                foreach ($quoted as $one) {
                    $found[] = [$path.':'.($number + 1), $one[2] ?? $one[1]];
                }
            }
        }

        return $found;
    }
}
