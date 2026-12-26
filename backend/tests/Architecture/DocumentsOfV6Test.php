<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What the documents of the workforce name is there, and what the sheets name on which it was built: classes and what they do, files, settings, commands and pages. */
final class DocumentsOfV6Test extends TestCase
{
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

    /** Where a class or a component that a document names may stand. */
    private const PLACES = ['app', 'tests', 'resources/js/components', 'resources/js/pages'];

    /** @var array<string, string>|null the files by the name of their class */
    private static ?array $files = null;

    private static ?string $ofThePhone = null;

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

    private function isThere(string $one): bool
    {
        // What it takes and gives back stands behind the name of a call, and its parts behind the name of a class.
        $one = (string) preg_replace('/(?<=\w)[({].*$/s', '', (string) preg_replace('/::query\(\).*$/', '', $one));

        return match (true) {
            // One of the modules, an area of one or of the workforce, or a whole namespace.
            preg_match('/^(?:App\\\\Domain\\\\)?([A-Z]\w*(?:\\\\[A-Z]\w*)*)$/', $one, $area) === 1 && array_any(['Domain/', 'Domain/Workforce/'], static fn (string $in): bool => is_dir(app_path($in.str_replace('\\', '/', $area[1])))) => true,
            str_starts_with($one, 'premier.') => Config::has($one),
            str_starts_with($one, 'premier:') => array_key_exists((string) strtok($one, ' '), Artisan::all()),
            // A page of the web client, or an address of the server.
            str_starts_with($one, '/') => $this->isAPage((string) strtok($one, '?')),
            preg_match('#^[\w./-]+/[\w./-]+\.\w+$#', $one) === 1 => $this->isAFile($one),
            preg_match('/^(?:\w+\\\\)*([A-Z][a-z]\w*)(?:::(\w+)(?:\(\))?)?$/', $one, $class) === 1 => $this->isAClass($class[1], $class[2] ?? null),
            // Files by their folder, several of them in braces, and `…` for more of the kind.
            preg_match('#^[A-Z]?[\w.]*/[\w./*{},…]+$#u', $one) === 1 => array_all($this->spelledOut($one), fn (string $path): bool => $this->isAFile($path)),
            // A word of a state, a table or a permission: those are held by the tests of what they name.
            default => true,
        };
    }

    /** @return list<string> */
    private function spelledOut(string $path): array
    {
        if (preg_match('/^([^{]*)\{([^}]*)\}(.*)$/u', $path, $of) !== 1) {
            return [$path];
        }

        return array_merge(...array_map(fn (string $one): array => $this->spelledOut($of[1].$one.$of[3]), array_filter(explode(',', $of[2]), static fn (string $one): bool => $one !== '…')));
    }

    private function isAFile(string $path): bool
    {
        $shape = str_replace('…', '*', $path);

        return array_any(['', 'app/', 'app/Domain/', 'resources/js/', '../', '../docs/v6/', '../docs/v6/handoff/', '../mobile/', '../mobile/lib/'], static fn (string $from): bool => array_any(['', '.php', '.vue', '.js'], static fn (string $end): bool => (glob(base_path($from.$shape.$end)) ?: []) !== []));
    }

    private function isAClass(string $class, ?string $part): bool
    {
        if (self::$files === null) {
            self::$files = [];
            foreach (self::PLACES as $place) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($place), \FilesystemIterator::SKIP_DOTS)) as $file) {
                    self::$files[$file->getBasename('.'.$file->getExtension())] = ($held = self::$files[$file->getBasename('.'.$file->getExtension())] ?? '') === '' ? $file->getPathname() : $held.'|'.$file->getPathname();
                }
            }
        }

        $paths = array_filter(explode('|', self::$files[$class] ?? ''));

        // Of the phone, where a file holds several.
        if ($paths === [] && $part === null) {
            self::$ofThePhone ??= implode("\n", array_map(static fn (\SplFileInfo $file): string => (string) file_get_contents($file->getPathname()), iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('../mobile/lib'), \FilesystemIterator::SKIP_DOTS)), false)));

            return preg_match('/^(?:abstract |final |sealed )*(?:class|mixin|enum) '.preg_quote($class, '/').'\b/m', self::$ofThePhone) === 1;
        }

        return $paths !== [] && ($part === null || array_any($paths, static fn (string $path): bool => preg_match('/\b(?:function|const|case|public(?: readonly)? [\w?|]+) [^\n;=(]*\b'.preg_quote($part, '/').'\b/', (string) file_get_contents($path)) === 1));
    }

    private function isAPage(string $path): bool
    {
        $shape = static fn (string $of): string => (string) preg_replace('#\{[^/]+\}|:\w+(?:\([^/]*\))?#', '*', trim($of, '/'));
        static $all = null;
        if ($all === null) {
            preg_match_all("#\bto: '(/[^']*)'#", implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob(resource_path('js/lib/{workforce,strategy}/pages/*.js'), GLOB_BRACE) ?: [])), $pages);
            preg_match_all("#\bpath: '(/[^']*)'#", (string) file_get_contents(resource_path('js/router.js')), $older);
            $all = array_map($shape, ['/workforce', ...$pages[1], ...$older[1], ...array_map(static fn ($route): string => (string) preg_replace('#^api/v1/#', '', $route->uri()), app('router')->getRoutes()->getRoutes())]);
        }

        // All that stand under it.
        if (str_ends_with($path, '/…') || str_starts_with($path, '/api/v1/')) {
            return array_any($all, static fn (string $one): bool => str_starts_with('api/v1/'.$one, $shape(str_replace('/…', '', $path))));
        }

        return in_array($shape($path), $all, true);
    }
}
