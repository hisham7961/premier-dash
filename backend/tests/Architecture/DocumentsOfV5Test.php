<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/** What the specification of V5 and the owner's order ask to be written down is there, and goes on being kept. */
final class DocumentsOfV5Test extends TestCase
{
    use TestsNamedInDocuments;

    private const SPECIFICATION = 'docs/specifications/MASTER_V5.md';

    private const DIRECTIVE = 'docs/v5/OWNER_DIRECTIVE.md';

    private const REPORT = 'docs/v5/FINAL_OWNER_REPORT_AR.md';

    /** Fewer words than this are a heading and a promise. */
    private const LEAST_WORDS = 200;

    /** What section 40 of the order asks the report to hold, in its words and order, and the part that answers it. */
    private const ASKED_OF_THE_REPORT = [
        'Pre-V5 stabilization results.' => 4,
        'Confirmed defects and corrections.' => 4,
        'Implementation of all nine approved V4 decisions.' => 5,
        'Preservation of the previous five V4 decisions.' => 6,
        'P1 and P2 status.' => 7,
        'Performance improvements and remaining limitations.' => 8,
        'Complete V5 requirement coverage.' => 9,
        'All twelve approved V5 decisions.' => 10,
        'Shared engines reused.' => 3,
        'Strategic business and brand knowledge.' => 11,
        'Actual public research capabilities.' => 12,
        'Competitive and market intelligence.' => 14,
        'Business Autopilot.' => 15,
        'Opportunity lifecycle.' => 16,
        'Executive intelligence.' => 17,
        'Financial and legal integration.' => 18,
        'Web and mobile functionality.' => 20,
        'Security and isolation evidence.' => 21,
        'Actual test counts and results.' => 22,
        'Actual build results.' => 22,
        'Final Git SHA.' => 22,
        'GitHub CI results.' => 22,
        'Migration and rollback instructions.' => 23,
        'Production deployment prerequisites.' => 24,
        'Remaining external limitations.' => 27,
        'V6 readiness decision.' => 28,
    ];

    #[Test]
    public function every_document_they_ask_for_is_there_and_says_something(): void
    {
        preg_match_all('#\bdocs/[\w./-]+\.md\b#', $this->document(self::SPECIFICATION).$this->document(self::DIRECTIVE), $named);
        $named = array_unique($named[0]);
        self::assertGreaterThan(15, count($named));

        foreach ($named as $path) {
            self::assertGreaterThan(self::LEAST_WORDS, count((array) preg_split('/\s+/', $this->document($path), flags: PREG_SPLIT_NO_EMPTY)), $path);
        }
    }

    #[Test]
    public function both_trackers_say_where_every_milestone_stands(): void
    {
        preg_match_all('/^- \*\*(M\d+) /m', $this->document(self::SPECIFICATION), $milestones);
        self::assertSame(array_map(static fn (int $nth): string => 'M'.$nth, range(0, 10)), $milestones[1]);
        $ofTheProject = explode('## 11. V5', $this->document('docs/IMPLEMENTATION_TRACKER.md'))[1] ?? '';
        $ofThePieces = $this->document('docs/v5/IMPLEMENTATION_TRACKER.md');

        foreach ($milestones[1] as $milestone) {
            self::assertSame(2, preg_match_all("/^\\| {$milestone}[ ,|]/m", explode('### 11.3', $ofTheProject)[0]), "{$milestone}: what it brought, and its gate");
            self::assertSame(1, preg_match("/^\\| {$milestone} /m", $ofThePieces), $milestone);
        }
    }

    #[Test]
    public function whoever_goes_on_finds_every_file_they_are_sent_to(): void
    {
        $this->assertEveryFileIsThere('docs/v5/RESUME_HERE.md');
    }

    /** The gates of the milestones name folders and classes of tests. A folder that moved would make a gate that tries nothing. */
    #[Test]
    public function every_gate_names_tests_that_are_there(): void
    {
        $gates = explode('### 11.3', explode('### 11.2', $this->document('docs/IMPLEMENTATION_TRACKER.md'))[1])[0];
        preg_match_all('#\b((?:Feature|Architecture|Unit)/[\w/]+(?:\.php)?)#', $gates, $named);
        self::assertGreaterThan(20, count($named[1]));

        foreach (array_unique($named[1]) as $path) {
            self::assertFileExists(base_path('tests/'.$path));
        }
    }

    #[Test]
    public function the_report_to_the_owner_answers_everything_that_was_asked_of_it(): void
    {
        preg_match_all('/^\* (.+)$/m', explode("\n40. FINAL RELEASE AND OWNER REPORT\n", $this->document(self::DIRECTIVE))[1], $asked);
        self::assertSame($asked[1], array_keys(self::ASKED_OF_THE_REPORT));

        $report = $this->document(self::REPORT);
        // A place that waits to be filled in is marked so, and a draft says at its head that it is one.
        self::assertDoesNotMatchRegularExpression('/[⟨⟩]/u', $report);
        self::assertStringNotContainsString('مسودة', explode("\n## 1. ", $report)[0]);

        foreach (array_unique(self::ASKED_OF_THE_REPORT) as $part) {
            self::assertGreaterThan(30, count((array) preg_split('/\s+/', self::partOf($report, $part), flags: PREG_SPLIT_NO_EMPTY)), "part {$part}");
        }
    }

    /** A figure in the report is the one on record: how much is done, on which commit it was tried, and in which run. */
    #[Test]
    public function the_report_to_the_owner_tells_the_figures_on_record(): void
    {
        $report = $this->document(self::REPORT);
        $coverage = self::partOf($report, 9);
        $delivered = json_decode($this->document('tools/v5/delivered.json'), true, 512, JSON_THROW_ON_ERROR);
        $states = array_count_values(array_column($delivered, 'state'));
        $told = array_map(intval(...), array_column(self::rowsOf($coverage), 1, 0));

        self::assertSame([
            'مختبَر' => ($states['tested'] ?? 0) + ($states['verified'] ?? 0),
            'منفَّذ بلا اختبار يخصّه وحده' => $states['implemented'] ?? 0,
            'جزئي' => $states['partial'] ?? 0,
            'لم يُنفَّذ' => $states['planned'] ?? 0,
            'ينتظر طرفًا خارجيًا' => $states['externally blocked'] ?? 0,
        ], array_diff_key($told, ['المجموع' => true]));
        self::assertSame(array_sum($told) - $told['المجموع'], $told['المجموع']);
        self::assertSame($told['المجموع'], preg_match_all('/^[A-Z][\w.]* \| /m', $this->document('tools/v5/requirements.txt')));

        // What is not finished is named there, one by one.
        foreach ($delivered as $number => $row) {
            if (! in_array($row['state'], ['tested', 'verified'], true)) {
                self::assertStringContainsString("`{$number}`", $coverage);
            }
        }

        $results = explode('### 11.4', explode('### 11.3', $this->document('docs/IMPLEMENTATION_TRACKER.md'))[1])[0];

        foreach (['/`([0-9a-f]{8,40})`/', '/\b(\d{11})\b/'] as $pattern) {
            self::assertSame(1, preg_match($pattern, self::partOf($report, 22), $named), $pattern);
            self::assertStringContainsString($named[1], $results);
        }
    }

    private static function partOf(string $report, int $part): string
    {
        self::assertSame(1, preg_match("/^## {$part}\. [^\n]+\n(.*?)(?=^## |\z)/msu", $report, $found), "there is no part {$part}");

        return $found[1];
    }

    /** @return list<list<string>> the cells of the lines of a table with two columns, without its head and without marks of weight */
    private static function rowsOf(string $part): array
    {
        preg_match_all('/^\| ([^|]+) \| ([^|]+) \|$/mu', $part, $lines, PREG_SET_ORDER);

        return array_map(static fn (array $line): array => [trim($line[1], ' *'), trim($line[2], ' *')], array_values(array_filter($lines, static fn (array $line): bool => preg_match('/\d/', $line[2]) === 1)));
    }
}
