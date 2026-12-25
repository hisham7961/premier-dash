<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Gateway\AiGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/**
 * What was written down before V5 began: what the one round found and what holds it since, the nine decisions of
 * the owner, and what only somebody else can bring, with what is off until they do.
 */
final class TheRoundBeforeV5Test extends TestCase
{
    use RefreshDatabase; // the settings are read from their table, whatever test ran before this one
    use TestsNamedInDocuments;

    private const FOLDER = 'docs/pre-v5-review/';

    /** What a new installation begins with, for each thing nobody has brought yet. */
    private const OFF = [
        'ODOO_PROVIDER' => 'mock', 'ODOO_API_KEY' => '', 'ODOO_PRIVATE_NETWORK' => 'false', 'ODOO_PRIVATE_RANGES' => '', 'OUTGOING_PROXY' => '',
        'LEGAL_EXTERNAL_SUBMISSION' => 'false', 'MAIL_MAILER' => 'log', 'PUSH_DRIVER' => 'null', 'FCM_ENABLED' => 'false', 'CLAMAV_ADDRESS' => '',
        'RESEARCH_RENDERER_URL' => '', 'RESEARCH_EGRESS_PROXY' => '',
    ];

    #[Test]
    public function the_round_counts_what_it_found_and_each_part_of_it_names_tests_that_are_there(): void
    {
        $page = $this->document(self::FOLDER.'REVIEW_AND_REMEDIATION.md');
        self::assertSame(1, preg_match('/(\d+) findings were handed in\. (\d+) were confirmed, (\d+) narrowed, (\d+) refuted\./', $page, $said));
        self::assertSame((int) $said[1], $said[2] + $said[3] + $said[4]);
        preg_match_all('/^\| ([A-Z][^|]+) \| *(\d*) *\| *(\d*) *\| *(\d*) *\|$/m', $page, $areas, PREG_SET_ORDER);
        $together = array_pop($areas);
        self::assertSame(['Together', 8], [$together[1], count($areas)]);

        foreach ([2, 3, 4] as $column) {
            self::assertSame((int) $together[$column], array_sum(array_map(intval(...), array_column($areas, $column))));
        }

        self::assertSame($said[2] + $said[3], $together[2] + $together[3] + $together[4]);

        $holds = explode('## 3. What holds now', $page)[1];
        preg_match_all('/^\*\*([^*]+)\*\* \(([^)]+)\)/m', $holds, $parts, PREG_SET_ORDER);
        self::assertCount(8, $parts, 'Every area that something was found in says what holds it now.');

        foreach ($parts as [, $area, $named]) {
            preg_match_all('#`([\w/.]+)`#', $named, $tests);
            self::assertNotEmpty($tests[1], $area);

            foreach ($tests[1] as $test) {
                self::assertTrue(array_any(["tests/Feature/{$test}.php", "tests/{$test}.php", "../{$test}"], static fn (string $path): bool => is_file(base_path($path))), "{$area}: {$test}");
            }
        }
    }

    #[Test]
    public function each_of_the_nine_decisions_says_what_was_settled_and_every_row_of_it_is_tested(): void
    {
        $page = $this->document(self::FOLDER.'OWNER_DECISIONS.md');
        preg_match_all('/^\| (\d) \| ([^|]+) \| ([^|]+) \|$/m', $page, $rows);
        preg_match_all('/^(\d)\. \*\*/m', $page, $settled);
        self::assertSame([array_map(strval(...), range(1, 9)), $rows[1]], [$rows[1], $settled[1]]);
        $states = array_column(array_filter(json_decode((string) file_get_contents(base_path('../tools/v5/delivered.json')), true), static fn (string $row): bool => preg_match('/^N\d\./', $row) === 1, ARRAY_FILTER_USE_KEY), 'state');
        self::assertGreaterThanOrEqual(45, count($states));
        self::assertSame(['tested'], array_values(array_unique($states)));
    }

    #[Test]
    public function what_only_somebody_else_can_bring_is_off_until_they_bring_it(): void
    {
        $this->assertEveryFileIsThere(self::FOLDER.'EXTERNAL_PREREQUISITES.md');
        preg_match_all('/^([A-Z_]+)=(.*)$/m', (string) file_get_contents(base_path('.env.example')), $lines);
        $begins = array_combine($lines[1], $lines[2]);
        $code = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob(config_path('*.php'))));

        foreach (self::OFF as $setting => $value) {
            self::assertSame($value, $begins[$setting] ?? null, $setting);
            // The same where the file of the installation does not name it at all.
            self::assertGreaterThan(0, preg_match_all("/env\\('{$setting}'(?:, ([^)]*))?\\)/", $code, $asked), $setting);
            self::assertSame([], array_values(array_diff($asked[1], ['', 'null', "''", $value, "'{$value}'"])), $setting);
        }

        self::assertFalse(AiGateway::enabled(), 'No model answers before somebody sets one up.');
    }
}
