<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * docs/v5/data/tests-of-section-30.md names the tests that hold the cases of section 30. Each case stands there in the
 * words of the specification, none is left out, and each test that is named is there.
 */
final class TestsOfSection30Test extends TestCase
{
    /** The rows of the matrix and how their paragraph of the specification begins. */
    private const PARAGRAPHS = [
        'S30.1' => 'Canonical context:', 'S30.2' => 'Research:', 'S30.3' => 'Website/social/reputation:', 'S30.4' => 'Competitor/market:',
        'S30.5' => 'Autopilot:', 'S30.6' => 'Strategy:', 'S30.8' => 'Decisions/briefings:', 'S30.11' => 'UX:',
    ];

    /** What stands between the cases, and what the specification itself calls a requirement outside the product. */
    private const BETWEEN = ['and', 'Deny', 'Test', 'Verify', 'Prove'];

    private const OUTSIDE = 'Real device/iOS build, authenticated or paid provider verification and production live data are separate explicit external prerequisites.';

    /** @return iterable<string, array{string, string}> */
    public static function paragraphs(): iterable
    {
        foreach (self::PARAGRAPHS as $row => $begins) {
            yield $row => [$row, $begins];
        }
    }

    #[Test]
    #[DataProvider('paragraphs')]
    public function every_case_of_the_paragraph_is_named_with_the_tests_that_hold_it(string $row, string $begins): void
    {
        $left = self::paragraph($begins);
        $cases = self::cases($row);
        $this->assertNotSame([], $cases);
        // The longer one first, so that a word within it is not taken for another case.
        uksort($cases, static fn (string $one, string $other): int => strlen($other) <=> strlen($one));

        foreach ($cases as $case => $tests) {
            $this->assertStringContainsString($case, $left, "{$row}: not the words of the specification.");
            $left = substr_replace($left, '', (int) strpos($left, $case), strlen($case));
            $this->assertNotSame([], $tests, "{$row}: {$case} has no test.");
            $this->assertSame([], array_values(array_filter($tests, static fn (string $test): bool => ! self::isThere($test))), "{$row}: {$case}");
        }

        $words = preg_split('/[\s,;.]+/', str_replace(self::OUTSIDE, '', $left), flags: PREG_SPLIT_NO_EMPTY);
        $this->assertSame([], array_values(array_diff((array) $words, self::BETWEEN)), "{$row}: a case of the specification that is not named.");
    }

    private static function paragraph(string $begins): string
    {
        foreach (file(self::root('docs/specifications/MASTER_V5.md'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (str_starts_with($line, '- '.$begins)) {
                return substr($line, strlen('- '.$begins));
            }
        }

        self::fail("No paragraph begins with {$begins}");
    }

    /** @return array<string, list<string>> each case with the tests beside it */
    private static function cases(string $row): array
    {
        $cases = [];
        $isIts = false;

        foreach (file(self::root('docs/v5/data/tests-of-section-30.md'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (str_starts_with($line, '## ')) {
                $isIts = str_starts_with($line, "## {$row} ");
            } elseif ($isIts && preg_match('/^\| (.+?) \| (.*) \|$/', $line, $found) === 1 && $found[1] !== 'Case') {
                $cases[$found[1]] = array_values(array_filter(explode('<br>', $found[2])));
            }
        }

        return $cases;
    }

    private static function isThere(string $test): bool
    {
        if (preg_match('#^`([\w/]+)::(\w+)`$#', $test, $of) === 1) {
            $file = self::root("backend/tests/{$of[1]}.php");

            return is_file($file) && str_contains((string) file_get_contents($file), "public function {$of[2]}(");
        }

        if (preg_match('/^`([\w\/.]+\.(?:test\.mjs|dart))`: `(.+)`$/', $test, $of) !== 1 || ! is_file($file = self::root($of[1]))) {
            return false;
        }

        return preg_match('/\b(?:test|testWidgets)\(\s*([\'"`])'.preg_quote($of[2], '/').'\1/', (string) file_get_contents($file)) === 1;
    }

    private static function root(string $path): string
    {
        return dirname(__DIR__, 3).'/'.$path;
    }
}
