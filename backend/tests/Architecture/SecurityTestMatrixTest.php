<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/**
 * Whatever was asked to be tried about who may open what has a row on one page, and every row names
 * tests that are there.
 *
 * What was asked for is read from where it was written: the two sections of the specification on
 * security and on tests, and the requirements of the owner's five decisions. So a scenario that loses
 * its row is told by its own words, and one that is added to the specification asks for one.
 */
final class SecurityTestMatrixTest extends TestCase
{
    use TestsNamedInDocuments;

    private const MATRIX = 'docs/v4/SECURITY_TEST_MATRIX.md';

    private const SPECIFICATION = 'docs/specifications/MASTER_V4.md';

    private const REQUIREMENTS = 'tools/v4/extraction.json';

    private const SECTIONS = ['## 29. Security and isolation', '## 31. Reliability, tests and observability'];

    /** The owner's five decisions, by the number of their section. */
    private const DECISIONS = [36, 37, 38, 39, 40];

    /** What the two sections ask for that no test of who may open what can answer. */
    private const ASKED_OF_OTHERS = [
        // The kinds of tests there have to be.
        'use unit/integration/e2e, deterministic calculation, historical effective-date, jurisdiction, ai eval, authorization, tenant/company isolation, workflow/approval, file security, api security, filing and xbrl validation, regression and performance tests',
        // How fast an answer is.
        'benchmark realistic multi-company legal queries, retrieval, exports, dashboards and large evidence packages; keep prior v3 performance targets visible',
    ];

    /** The words between two things that are asked for. */
    private const BETWEEN = [
        'enforce server-side scope and authorization for', 'prevent cross-company disclosure via',
        'for sources and integrations use', 'required security scenarios:', 'preserve', 'from v3', 'extend',
        'enforce', 'test', 'use', 'and', 'or',
    ];

    /** A class is about who may open what when it lies in one of these folders or its name says so. */
    private const FOLDERS = ['Feature/Access/', 'Feature/Approvals/', 'Feature/Auth/'];

    private const NAMES = [
        'Access', 'Adviser', 'Approval', 'Authorization', 'Autonomy', 'CompanyAuthority', 'CrossConnection', 'Custody',
        'DataRoom', 'Door', 'Encrypt', 'Escalat', 'Grant', 'Hardening', 'Host', 'Injection', 'Isolat', 'Lockout',
        'NeverReaches', 'Obey', 'Outbound', 'Outside', 'Permission', 'Privacy', 'Privileg', 'ReadOnly', 'Reader',
        'Reauth', 'Recover', 'Redact', 'Restore', 'Revo', 'Rotation', 'Scope', 'Scrub', 'Sealed', 'Secret',
        'SecondFactor', 'Visib',
    ];

    /** Classes the folder or the name would take for one, and what they are about. */
    private const ABOUT_SOMETHING_ELSE = [
        'TheReaderTest' => 'how the pages of a provider are read: to their end, once, and strictly',
        'HostileCasesTest' => 'what an employee makes of a text addressed to a machine: one field of docs/v6/data/cases.md, worked out by hand',
        'ApprovalsAtTheSameMomentTest' => 'two people at one request at the same moment, and one press being one request',
        'ApiContractTest' => 'which versions of the phone the server still answers',
        'ContractHeaderSpellingTest' => 'how the phone writes its version',
        'MobileClientContractTest' => 'what the phone sends in the words the server reads',
        'CompanyScopeDiagnosisTest' => 'the sentence for a company the account in Odoo may not read',
        'LastOnTheTrailTest' => 'what an answer that is kept until something happens to a company goes with',
        'TaxBaseScopeTest' => 'which side of the books an amount is taxed on',
        'WordsAreForReadersTest' => 'how a sentence is worded, for whoever may read it',
    ];

    #[Test]
    public function every_row_names_tests_that_are_there(): void
    {
        $rows = $this->rows();

        self::assertSame(range(1, count($rows)), array_map(intval(...), array_column($rows, 'number')), 'the rows are numbered from one without a gap');
        self::assertSame(
            preg_match_all('/^\|(?! # \|)(?!-)/m', $this->document(self::MATRIX)),
            count($rows),
            'a line of a table was not read: it needs a number, what was asked for, what has to happen and its tests',
        );

        foreach ($rows as $row) {
            $this->assertEveryTestIsThere($row['tests'], "Row {$row['number']}, {$row['asked']},");
        }
    }

    #[Test]
    public function everything_the_specification_asks_for_has_a_row(): void
    {
        $asked = [];

        foreach ($this->rows() as $row) {
            array_push($asked, ...explode('; ', $row['asked']));
        }

        $known = array_map(mb_strtolower(...), [...$asked, ...self::ASKED_OF_OTHERS, ...self::BETWEEN]);
        usort($known, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach (self::SECTIONS as $heading) {
            $left = mb_strtolower($this->section($heading));

            foreach ($known as $words) {
                $left = (string) preg_replace('/(?<![\w-])'.preg_quote($words, '/').'(?![\w-])/u', "\n", $left);
            }

            self::assertSame([], self::words($left), "{$heading} asks for this in words no row holds");
        }
    }

    #[Test]
    public function every_requirement_of_the_five_decisions_has_a_row(): void
    {
        /** @var list<array{owner_section?: int, capabilities?: list<array{id: string}>}> $sections */
        $sections = json_decode($this->document(self::REQUIREMENTS), true, flags: JSON_THROW_ON_ERROR);
        $required = [];

        foreach ($sections as $section) {
            if (in_array($section['owner_section'] ?? null, self::DECISIONS, true)) {
                array_push($required, ...array_column($section['capabilities'], 'id'));
            }
        }

        self::assertNotEmpty($required);

        $answered = [];

        foreach ($this->rows() as $row) {
            if (preg_match('/^(R\d+\.\d+) /', $row['asked'], $id) === 1) {
                $answered[$id[1]] = true;
            }
        }

        self::assertSame([], array_values(array_diff($required, array_keys($answered))), 'a requirement of a decision has no row');
        self::assertSame([], array_values(array_diff(array_keys($answered), $required)), 'a row names a requirement no decision has');
    }

    #[Test]
    public function a_test_about_who_may_open_what_stands_in_one_of_the_three_documents(): void
    {
        $named = [];

        // And the page each part of the strategic center and of the two centers after it has about its records and who may open them.
        // One in capitals says how something is written down, and holds no record of its own.
        $ofTheCenter = array_map(static fn (string $page): string => (string) strstr($page, 'docs/v'), glob(base_path('../docs/v[567]/data/[a-z]*.md')) ?: []);

        foreach ($ofTheCenter as $page) {
            $this->assertEveryTestIsThere($this->document($page), $page);
        }

        foreach ([self::MATRIX, 'docs/V4_ISOLATION_MATRIX.md', 'docs/V4_THREAT_MODEL.md', ...$ofTheCenter] as $document) {
            foreach (self::testsNamedIn($this->document($document)) as [$file]) {
                $named[$file] = true;
            }
        }

        $about = array_filter(self::classes(), static fn (string $folder, string $class): bool => preg_match('/'.implode('|', self::NAMES).'/', $class) === 1
            || array_filter(self::FOLDERS, static fn (string $one): bool => str_starts_with($folder, $one)) !== [], ARRAY_FILTER_USE_BOTH);

        self::assertSame(
            [],
            array_values(array_filter(
                array_keys($about),
                static fn (string $class): bool => ! isset($named[$class.'.php']) && ! isset(self::ABOUT_SOMETHING_ELSE[$class]),
            )),
            'a test about who may open what stands in no row of '.self::MATRIX.': give it one, or say here what else it is about',
        );
        self::assertSame([], array_diff(array_keys(self::ABOUT_SOMETHING_ELSE), array_keys($about)), 'a class that is named here is gone');
    }

    #[Test]
    public function every_file_the_page_names_is_there(): void
    {
        $this->assertEveryFileIsThere(self::MATRIX);
    }

    /** @return list<array{number: string, asked: string, tests: string}> */
    private function rows(): array
    {
        preg_match_all('/^\| (?<number>\d+) \| (?<asked>[^|]+) \| [^|]+ \| (?<tests>.+) \|$/m', $this->document(self::MATRIX), $rows, PREG_SET_ORDER);
        self::assertNotEmpty($rows);

        return $rows;
    }

    /** The text of a section, the first one of that name: the specification has the owner's own words behind it. */
    private function section(string $heading): string
    {
        self::assertSame(1, preg_match('/^'.preg_quote($heading, '/').'[^\n]*\n(.*?)(?=^## )/ms', $this->document(self::SPECIFICATION), $section), "the specification has no {$heading}");

        return $section[1];
    }

    /** @return list<string> what is more than a full stop or a comma */
    private static function words(string $text): array
    {
        return array_values(array_filter(array_map(static fn (string $line): string => trim($line, " \t\r.,;:"), explode("\n", $text))));
    }

    /** @return array<string, string> class => the folder it lies in */
    private static function classes(): array
    {
        $classes = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            /** @var \SplFileInfo $file */
            if (str_ends_with($file->getFilename(), 'Test.php')) {
                $classes[$file->getBasename('.php')] = str_replace(base_path('tests').'/', '', $file->getPath()).'/';
            }
        }

        ksort($classes);

        return $classes;
    }
}
