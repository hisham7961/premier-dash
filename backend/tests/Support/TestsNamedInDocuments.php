<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Reads out of a document which tests and which files it names, and looks each of them up.
 *
 * A test of the server is named by its class and method, one of the web or the phone by its file and
 * its words: `SomethingTest::what_it_says`, `something.test.mjs::what it says`.
 */
trait TestsNamedInDocuments
{
    /** @var array<string, string>|null file name => what it holds */
    private static ?array $tests = null;

    private function assertEveryTestIsThere(string $text, string $where): void
    {
        $named = self::testsNamedIn($text);

        self::assertNotEmpty($named, "{$where} names no test");
        self::assertSame(substr_count($text, '::'), count($named), "{$where} names a test in a way this cannot read");

        foreach ($named as [$file, $test]) {
            self::assertArrayHasKey($file, self::tests(), "{$where} names {$file}");
            self::assertSame(1, preg_match(self::written($file, $test), self::tests()[$file]), "{$where} names a test that is not in {$file}: {$test}");
        }
    }

    /** @return list<array{string, string}> the file it is in and what it is called */
    private static function testsNamedIn(string $text): array
    {
        preg_match_all('/`([A-Za-z]+Test)::([a-z_0-9]+)`|`(\w+(?:\.test\.mjs|_test\.dart))::([^`]+)`/', $text, $found, PREG_SET_ORDER);

        return array_map(
            static fn (array $one): array => ($one[3] ?? '') === '' ? [$one[1].'.php', $one[2]] : [$one[3], $one[4]],
            $found,
        );
    }

    /** Every file a document, or this part of it, names in its text, in a link or on a line of its own is there. */
    private function assertEveryFileIsThere(string $document, ?string $part = null): void
    {
        preg_match_all('/`((?:backend|docs|scripts|mobile|tools)\/[^`]+)`|\]\(([^)#]+)\)|^(scripts\/\S+)$/m', $part ?? $this->document($document), $named, PREG_SET_ORDER);
        self::assertNotEmpty($named);

        foreach ($named as $match) {
            $path = ($match[2] ?? '') !== '' ? dirname($document).'/'.$match[2] : ($match[3] ?? $match[1]);
            self::assertFileExists(base_path('../'.$path), "{$document} names it");
        }
    }

    private function document(string $path): string
    {
        $file = base_path('../'.$path);
        self::assertFileExists($file);

        return (string) file_get_contents($file);
    }

    /** How a test of that name stands in its file. A method of the server that is no test is not taken for one. */
    private static function written(string $file, string $test): string
    {
        $name = preg_quote($test, '/');

        return match (true) {
            ! str_ends_with($file, '.php') => '/\b(?:test|testWidgets)\(\s*([\'"])'.$name.'\1/',
            str_starts_with($test, 'test') => '/\bfunction '.$name.'\(/',
            default => '/#\[Test\](?:(?!\bfunction\b).)*\bfunction '.$name.'\(/s',
        };
    }

    /** @return array<string, string> */
    private static function tests(): array
    {
        if (self::$tests === null) {
            self::$tests = [];

            foreach ([base_path('tests'), resource_path('js'), base_path('../mobile/test')] as $folder) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    /** @var \SplFileInfo $file */
                    if (preg_match('/Test\.php$|\.test\.mjs$|_test\.dart$/', $file->getFilename()) === 1) {
                        self::$tests[$file->getFilename()] = (self::$tests[$file->getFilename()] ?? '').file_get_contents($file->getPathname());
                    }
                }
            }
        }

        return self::$tests;
    }
}
