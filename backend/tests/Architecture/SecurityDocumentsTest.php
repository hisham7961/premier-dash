<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The threat model and the isolation matrix say what the code does and which test proves it. Both
 * are read here against the code, so that neither goes on saying it after it has stopped being true.
 */
final class SecurityDocumentsTest extends TestCase
{
    private const THREATS = 'docs/V4_THREAT_MODEL.md';

    private const MATRIX = 'docs/V4_ISOLATION_MATRIX.md';

    /** The eleven the owner asked for, in the owner's words. */
    private const ELEVEN = [
        'IDOR', 'Cross-company leakage', 'Prompt injection', 'Unsafe document parsing', 'SSRF', 'Malicious rule packs',
        'Approval replay', 'Stale law', 'Unauthorized exports', 'Role escalation', 'External connector retries',
    ];

    /** A test is named by its class and method, or by the browser's file and the words of the test. */
    private const NAMED = '/`([A-Za-z]+Test)::([a-z_0-9]+)`|`([A-Za-z]+\.test\.mjs)::([^`]+)`/';

    /** @var array<string, string>|null file name => what it holds */
    private static ?array $tests = null;

    #[Test]
    public function every_threat_has_a_control_that_is_there_a_test_that_is_there_and_says_what_is_left(): void
    {
        $parts = preg_split('/^### \d+\. (.+)$/m', $this->document(self::THREATS), flags: PREG_SPLIT_DELIM_CAPTURE);
        self::assertIsArray($parts);
        // The last one runs on into the next heading of the document.
        $sections = array_map(static fn (string $text): string => explode("\n## ", $text)[0], array_slice($parts, 2, null, true));
        $found = [];

        for ($at = 1; $at < count($parts); $at += 2) {
            $found[$parts[$at]] = $sections[$at + 1];
        }

        self::assertSame(self::ELEVEN, array_keys($found));

        foreach ($found as $threat => $said) {
            self::assertMatchesRegularExpression('/\*\*Controls\*\*\n(- .+\n)+/', $said, "{$threat} names no control");
            self::assertMatchesRegularExpression('/\*\*Tests\*\*\n(- .+\n)+/', $said, "{$threat} names no test");
            self::assertMatchesRegularExpression('/\*\*What is left\.\*\* \w+/', $said, "{$threat} does not say what is left");

            preg_match_all('/`(backend\/[^`]+)`/', $said, $controls);
            self::assertNotEmpty($controls[1], "{$threat} names no file");
            $this->assertEveryTestIsThere($said, $threat);
        }
    }

    #[Test]
    public function every_way_in_names_a_test_that_is_there(): void
    {
        preg_match_all('/^\| (\d+) \| ([^|]+) \| ([^|]+) \| (.+) \|$/m', $this->document(self::MATRIX), $rows, PREG_SET_ORDER);

        self::assertGreaterThanOrEqual(29, count($rows));
        self::assertSame(range(1, count($rows)), array_map(static fn (array $row): int => (int) $row[1], $rows));

        foreach ($rows as [, $number, $wayIn, , $proof]) {
            $this->assertEveryTestIsThere($proof, "row {$number}, {$wayIn}");
        }
    }

    #[Test]
    public function every_file_either_document_names_is_there(): void
    {
        foreach ([self::THREATS, self::MATRIX] as $document) {
            preg_match_all('/`((?:backend|docs|scripts)\/[^`]+)`|\]\(([^)#]+)\)|^(scripts\/\S+)$/m', $this->document($document), $named, PREG_SET_ORDER);
            self::assertNotEmpty($named);

            foreach ($named as $match) {
                $path = ($match[2] ?? '') !== '' ? dirname($document).'/'.$match[2] : ($match[3] ?? $match[1]);
                self::assertFileExists(base_path('../'.$path), "{$document} names it");
            }
        }
    }

    #[Test]
    public function the_matrix_says_when_the_gate_was_last_run_and_with_what_result(): void
    {
        self::assertMatchesRegularExpression(
            '/^Last run: \d{4}-\d{2}-\d{2}, \d+ server tests passed \([\d,]+ assertions\) and \d+ in the browser\'s suite, none failed\.$/m',
            $this->document(self::MATRIX),
        );
    }

    private function assertEveryTestIsThere(string $text, string $where): void
    {
        self::assertGreaterThan(0, preg_match_all(self::NAMED, $text, $named, PREG_SET_ORDER), "{$where} names no test");
        self::assertSame(substr_count($text, '::'), count($named), "{$where} names a test in a way this cannot read");

        foreach ($named as $test) {
            $browser = ($test[3] ?? '') !== '';
            $file = $browser ? $test[3] : $test[1].'.php';
            self::assertArrayHasKey($file, self::tests(), "{$where} names {$file}");
            self::assertStringContainsString(
                $browser ? "test('{$test[4]}'" : "function {$test[2]}(",
                self::tests()[$file],
                "{$where} names a test that is not in {$file}",
            );
        }
    }

    /** @return array<string, string> */
    private static function tests(): array
    {
        if (self::$tests === null) {
            self::$tests = [];

            foreach ([base_path('tests'), resource_path('js')] as $folder) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    /** @var \SplFileInfo $file */
                    if (preg_match('/Test\.php$|\.test\.mjs$/', $file->getFilename()) === 1) {
                        self::$tests[$file->getFilename()] = (self::$tests[$file->getFilename()] ?? '').file_get_contents($file->getPathname());
                    }
                }
            }
        }

        return self::$tests;
    }

    private function document(string $path): string
    {
        $file = base_path('../'.$path);
        self::assertFileExists($file);

        return (string) file_get_contents($file);
    }
}
