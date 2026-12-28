<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WhatADocumentNames;
use Tests\TestCase;

/** What the documents of the workforce name is there, and what the sheets name on which it was built: classes and what they do, files, settings, commands and pages. */
final class DocumentsOfV6Test extends TestCase
{
    use WhatADocumentNames;

    private const AREAS = ['Domain/Workforce/'];

    private const DOCUMENTS = '../docs/v6/';

    /** Fewer words than this are a heading and a promise. */
    private const LEAST_WORDS = 200;

    /** What paragraph 30 asks the report to cover, in its words and order, and the parts that answer it. */
    private const ASKED_OF_THE_REPORT = [
        'what reused vs extended' => [3], 'all 10 decisions' => [4], 'organization/staff catalog and scope' => [5], 'orchestration' => [6], 'learning/benchmark/actual cost' => [7, 8],
        'human collaboration' => [9], 'security/quality' => [10, 15], 'Office/Management views and real activity demonstration' => [11, 12, 13], 'web/mobile parity' => [13],
        'known limits' => [20, 21], 'owner approvals' => [18, 19], 'evidence of all tests and commits' => [16],
    ];

    /** As many clusters of tests has paragraph 28. */
    private const CLUSTERS = 14;

    /** @return array<string, array{string, list<string>}> the document, and what it has to speak of */
    public static function documents(): array
    {
        return [
            'work' => ['ORCHESTRATION_AND_HUMAN_AI_COLLABORATION', ['`Work\RunBook`', '`needs_approval`', '`in_review`', '`cancelled`']],
            'cost' => ['PERFORMANCE_BUDGET_AND_MODEL_ROUTING', ['`premier.workforce.ceilings.tokens`', '`Ai\Routing\Router`']],
            'gov' => ['GOVERNANCE_ISOLATION_AND_APPROVALS', ['`ApprovalGate`', '`AuthorityCeiling`', '`emergency`']],
            'ops' => ['OPERATIONS_RECOVERY_AND_QUALITY', ['`TriggerCatalogue`', '`TakeUpAgain`', '`QualityRules`', '`Contradictions`', '`AdviceTaken`']],
            'design' => ['ARCHITECTURE_AND_REUSE', ['`Workforce\Offices\OfficeContext`', '`workforce_orders`', '`OfficesInReach`']],
            'studio' => ['WORKFORCE_ORGANIZATION_AND_STUDIO', ['`Builder`', '`Comparison`']],
            'skills' => ['SKILL_REGISTRY_AND_AGENT_LIFECYCLE', ['`SkillDesk::use`', '`AnswersASkill`']],
            'memory' => ['MEMORY_ACADEMY_AND_EVALUATION', ['`Curricula`', '`TrialDesk`', '`PlaceOfPractice`']],
            'office' => ['OFFICE_DESIGN_AND_STATE_MAPPING', ['`StateMapping`', '`HowSomebodyStandsTest`']],
            'reuse' => ['handoff/reuse/README', ['`Domain/Approvals/{ApprovalGate,DecisionRules}`', '`Domain/Support/WorkTurns`']],
            ...array_map(static fn (string $sheet): array => ["../v5/handoff/reuse/{$sheet}", []], ['ai' => 'ai', 'arch' => 'arch', 'fin' => 'fin', 'odoo' => 'odoo', 'perf' => 'perf', 'sec' => 'sec', 'tax' => 'tax', 'ux' => 'ux']),
            'stands' => ['handoff/STANDS', ['`GovAnswer::requests`', '`TakesAdvice`']],
            'way' => ['PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK', ['`premier:before-older-release --write`', '`set_aside_for_an_older_release`', '`OffAndOnAgainTest`']],
            'upgrade' => ['UPGRADE', ['`premier:upgrade --dry-run`', '`supervisor-workforce`']],
            'operating' => ['OPERATORS_GUIDE', ['`/workforce/settings`', '`/workforce/emergency`', '`WORKFORCE_RUNS_AT_ONCE`', '`premier:workforce-turns`']],
            'decisions' => ['OWNER_DECISIONS', ['`/workforce/costs/budgets`', '`/admin/ai`']],
            'shell' => ['NAVIGATION_PARITY_AND_ACCESSIBILITY', ['`PageRegistry`', '`workforceWebOnly`', '`lib/workforce/sitemap.js`']],
            // What whoever goes on begins with, and what the office was drawn from.
            'gate' => ['READINESS_BEFORE_V6', ['`d52fdb57`']],
            'resume' => ['RESUME_HERE', ['`claude/v6-ai-workforce`']],
            'tracker' => ['IMPLEMENTATION_TRACKER', ['`handoff/briefs/README.md`']],
            'direction' => ['OFFICE_VISUAL_DIRECTION', []],
            'isolation' => ['data/isolation', []],
            'acceptance' => ['data/acceptance', ['| 120 |']],
        ];
    }

    /** @param list<string> $speaksOf */
    #[Test]
    #[DataProvider('documents')]
    public function what_a_document_of_the_workforce_names_is_there(string $name, array $speaksOf): void
    {
        $text = (string) file_get_contents(base_path("../docs/v6/{$name}.md"));
        self::assertGreaterThan(self::LEAST_WORDS, count((array) preg_split('/\s+/', $text, flags: PREG_SPLIT_NO_EMPTY)));
        self::assertSame([], array_values(array_filter($speaksOf, static fn (string $word): bool => ! str_contains($text, $word))), $name);

        preg_match_all('/`([^`\n]+)`/', $text, $named);
        self::assertSame([], array_values(array_filter(array_unique($named[1]), fn (string $one): bool => ! $this->isThere($one))), $name);
    }

    #[Test]
    public function every_requirement_has_one_row_and_what_was_asked_for_stands_beside_it(): void
    {
        $read = self::read(...);
        preg_match_all('/^([A-Z][A-Z0-9.]*) \| /m', $read('tools/v6/requirements.txt'), $asked);
        preg_match_all('/^\| ([A-Z][A-Z0-9.]*) \| .* \| (?:planned|partial|implemented|tested|verified|externally blocked) \|/m', $read('docs/v6/REQUIREMENT_COMPLETION_MATRIX.md'), $rows);
        self::assertGreaterThan(300, count($asked[1]));
        self::assertEqualsCanonicalizing($asked[1], $rows[1]);

        // The specification with all its paragraphs, the owner's words, and the tracker that leads to both.
        preg_match_all('/^## (\d+)\. /m', $read('docs/specifications/MASTER_V6.md'), $paragraphs);
        self::assertSame(range(0, 31), array_map(intval(...), array_values(array_unique($paragraphs[1]))));
        self::assertStringContainsString('PREMIER DASH V6', $read('docs/v6/OWNER_DIRECTIVE.md'));
        self::assertMatchesRegularExpression('/^## \d+\. V6, .*$[\s\S]*MASTER_V6\.md[\s\S]*OWNER_DIRECTIVE\.md/m', $read('docs/IMPLEMENTATION_TRACKER.md'));
    }

    /** The tracker of the project, as for V5: what each milestone brought, the gate that proves what paragraph 29 asks of it, and tests that are there. */
    #[Test]
    public function every_milestone_says_where_it_stands_and_what_proves_it(): void
    {
        preg_match_all('/^- \*\*(M\d+) /m', self::read('docs/specifications/MASTER_V6.md'), $milestones);
        self::assertSame(array_map(static fn (int $nth): string => 'M'.$nth, range(0, 10)), $milestones[1]);
        [, $brought, $gates] = explode('### 12.', explode("\n## 12. V6", self::read('docs/IMPLEMENTATION_TRACKER.md'))[1]);

        foreach ($milestones[1] as $milestone) {
            self::assertMatchesRegularExpression("/^\\| {$milestone}[ ,|]/m", $brought, "{$milestone}: what it brought");
            self::assertMatchesRegularExpression("/^\\| {$milestone}[ ,|]/m", $gates, "{$milestone}: its gate");
        }

        preg_match_all('#\b((?:Feature|Architecture|Unit)/[\w/]+(?:\.php)?)#', $gates, $named);
        self::assertGreaterThan(30, count($named[1]));

        foreach (array_unique($named[1]) as $path) {
            self::assertFileExists(base_path('tests/'.$path));
        }
    }

    /** Paragraph 28 in its own words: each part with tests that are there, or with what could not be shown. What nobody could try is told nowhere as done. */
    #[Test]
    public function every_part_of_the_clusters_names_tests_that_are_there(): void
    {
        $written = glob(base_path('../tools/v6/clusters/*.json')) ?: [];
        $page = self::read('docs/v6/TEST_CLUSTERS.md');
        self::assertSame(self::CLUSTERS - count($written), substr_count($page, 'Not written down yet'));
        $titles = 0;

        foreach ($written as $path) {
            foreach (json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['held'] as $part) {
                self::assertTrue(($part['tests'] ?? []) !== [] || trim($part['not_shown'] ?? '') !== '', basename($path).': '.$part['says']);
                self::assertStringContainsString($part['not_shown'] ?? '', $page);

                foreach ($part['tests'] ?? [] as $file => $names) {
                    $code = str_replace(["\\'", '\\"'], ["'", '"'], self::read($file));

                    foreach ($names as $name) {
                        self::assertStringContainsString($name, $code, $file);
                        $titles++;
                    }
                }
            }
        }

        self::assertGreaterThan(300, $titles);
    }

    #[Test]
    public function the_report_to_the_owner_answers_everything_that_was_asked_of_it(): void
    {
        self::assertSame(1, preg_match('/Final Arabic report covering (.+?)\\. This is final/', self::read('docs/specifications/MASTER_V6.md'), $asked));
        self::assertSame(explode(', ', $asked[1]), array_keys(self::ASKED_OF_THE_REPORT));

        // A place that waits to be filled in is marked so, and a draft says at its head that it is one.
        $report = self::read('docs/v6/FINAL_OWNER_REPORT_AR.md');
        self::assertDoesNotMatchRegularExpression('/[⟨⟩]/u', $report);
        self::assertStringNotContainsString('مسودة', explode("\n## 1. ", $report)[0]);

        // The last is what paragraph 30 recommends for the time after it.
        foreach (array_unique([...array_merge(...array_values(self::ASKED_OF_THE_REPORT)), 14, 17, 22]) as $part) {
            self::assertGreaterThan(30, count((array) preg_split('/\s+/', self::partOf($report, $part), flags: PREG_SPLIT_NO_EMPTY)), "part {$part}");
        }

        // Its tests are those of all fourteen clusters.
        self::assertStringNotContainsString('Not written down yet', self::read('docs/v6/TEST_CLUSTERS.md'));

        foreach (range(1, 10) as $decision) {
            self::assertStringContainsString(sprintf('D%02d', $decision), self::partOf($report, 4));
        }
    }

    /** A figure in the report is the one on record: how much is done, what is not, on which commit it was tried, and in which run. */
    #[Test]
    public function the_report_to_the_owner_tells_the_figures_on_record(): void
    {
        $report = self::read('docs/v6/FINAL_OWNER_REPORT_AR.md');
        $delivered = json_decode(self::read('tools/v6/delivered.json'), true, 512, JSON_THROW_ON_ERROR);
        $finished = array_filter($delivered, static fn (array $row): bool => in_array($row['state'], ['tested', 'verified'], true));

        self::assertSame(1, preg_match('/(\d+) متطلبًا من (\d+) مكتمل ومختبَر/u', self::partOf($report, 1), $told));
        self::assertSame([count($finished), preg_match_all('/^[A-Z][\w.]* \| /m', self::read('tools/v6/requirements.txt'))], [(int) $told[1], (int) $told[2]]);

        foreach (array_keys(array_diff_key($delivered, $finished)) as $number) {
            self::assertStringContainsString("`{$number}`", self::partOf($report, 20));
        }

        $results = explode('### 12.4', explode('### 12.3', self::read('docs/IMPLEMENTATION_TRACKER.md'))[1])[0];

        foreach (['/`([0-9a-f]{8,40})`/', '/\b(\d{11})\b/'] as $pattern) {
            self::assertSame(1, preg_match($pattern, explode("\n## 1. ", $report)[0], $named), $pattern);
            self::assertStringContainsString($named[1], $results);
        }
    }

    #[Test]
    public function what_is_not_there_is_found(): void
    {
        foreach (['NoSuchClass', 'Work\RunTurns::noSuchThing()', 'premier.workforce.no_such', 'premier:no-such', '/workforce/no-such', 'docs/no-such.md'] as $one) {
            self::assertFalse($this->isThere($one), $one);
        }
    }

    private static function partOf(string $report, int $part): string
    {
        self::assertSame(1, preg_match("/^## {$part}\\. [^\n]+\n(.*?)(?=^## |\\z)/msu", $report, $found), "there is no part {$part}");

        return $found[1];
    }

    private static function read(string $path): string
    {
        return (string) file_get_contents(base_path('../'.$path));
    }
}
