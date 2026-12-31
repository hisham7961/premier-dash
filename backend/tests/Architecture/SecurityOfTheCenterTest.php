<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Gateway\ChatClient;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Reporting\ReportWriter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ReadsTheLegalCode;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/**
 * The page about isolation, security and approvals of the strategic center says of every threat, decision and
 * engine that was asked for what holds, and names a test or a way that is there.
 */
final class SecurityOfTheCenterTest extends TestCase
{
    use ReadsTheLegalCode;
    use TestsNamedInDocuments;

    private const PAGE = 'docs/v5/ISOLATION_SECURITY_AND_APPROVALS.md';

    private const SPECIFICATION = 'docs/specifications/MASTER_V5.md';

    private const DIRECTIVE = 'docs/v5/OWNER_DIRECTIVE.md';

    private const ITS_CODE = '#^(?:Domain/(?:Strategy|Research)|Providers/(?:Strategy|Research)|Jobs/Strategy|Http/(?:Controllers/Api/V1|Requests|Resources)/Strategy)/#';

    /**
     * Work that one class does for everybody: whose it is, what doing it again would look like, and an example.
     *
     * @var array<string, array{0: class-string, 1: string, 2: string}>
     */
    private const DONE_ONCE = [
        'turns one currency into another' => [CurrencyConverter::class, '/\bcurrency_rates?\b|\bCurrencyRate(?:Day)?::/', 'DB::table("currency_rates")->value("rate");'],
        'writes on the audit trail' => [AuditLogger::class, '/\bAuditLog::(?:query\(\)[^;]*->)?(?:create|forceCreate|insert)\(|\bnew AuditLog\b/', 'AuditLog::query()->create([]);'],
        'records an approval' => [ApprovalGate::class, '/\bApproval::(?:query\(\)[^;]*->)?(?:create|forceCreate|insert)\(|\bnew Approval\b/', 'Approval::query()->create([]);'],
        'writes a file somebody takes away' => [ReportWriter::class, '/\bfputcsv\(|OpenSpout\\\\Writer|PhpSpreadsheet|Browsershot|\b(?:Dompdf|Mpdf|TCPDF)\b/', 'fputcsv($handle, $row);'],
        'asks a language model' => [ChatClient::class, '/\bApp\\\\Domain\\\\Ai\\\\Gateway\\\\|chat\/completions|\bapi\.(?:openai|anthropic)\b/', 'use App\Domain\Ai\Gateway\ChatClient;'],
        'tells somebody something' => [NotificationDispatcher::class, '/\bNotification::(?:query\(\)[^;]*->)?(?:create|forceCreate|insert)\(|\bnew Notification\b/', 'Notification::query()->create([]);'],
    ];

    #[Test]
    public function every_threat_of_the_specification_says_what_holds_and_names_tests_that_are_there(): void
    {
        self::assertSame(1, preg_match('/^Threat model includes (.+?)\. /m', $this->document(self::SPECIFICATION), $said));
        $asked = preg_split('/, | and (?=\S+ \S+$)/', $said[1]) ?: [];
        self::assertGreaterThan(14, count($asked));

        $rows = self::rows($this->part('2. The threats of the specification'), 3);
        self::assertSame($asked, array_column($rows, 0));

        foreach ($rows as [$threat, $holds, $tests]) {
            self::assertGreaterThan(40, mb_strlen($holds), $threat);
            $this->assertEveryTestIsThere($tests, $threat);
        }
    }

    #[Test]
    public function every_other_test_it_names_is_there_and_so_is_every_file(): void
    {
        $this->assertEveryTestIsThere($this->document(self::PAGE), self::PAGE);
        $this->assertEveryFileIsThere(self::PAGE);

        foreach (['1. Whose a record is', '3. What leaves, and through which door', '4. Approvals', '7. What the pipeline looks at'] as $part) {
            self::assertStringContainsString('Held by `', $this->part($part), $part);
        }
    }

    #[Test]
    public function the_five_decisions_and_the_nine_each_name_the_classes_that_hold_them(): void
    {
        preg_match_all('/^\d+\. DECISION (\d) — (.+)$/m', $this->document(self::DIRECTIVE), $nine);
        self::assertCount(9, $nine[1]);

        $rows = self::rows($this->part('5. The decisions that stood before V5'), 3);
        self::assertSame(['O1', 'O2', 'O3', 'O4', 'O5', ...$nine[1]], array_column($rows, 0));
        self::assertSame($nine[2], array_map(mb_strtoupper(...), array_slice(array_column($rows, 1), 5)));

        foreach ($rows as [, $decision, $classes]) {
            preg_match_all('/`(\w+Test)`/', $classes, $named);
            self::assertNotEmpty($named[1], $decision);

            foreach ($named[1] as $class) {
                self::assertSame(1, preg_match('/#\[Test\]|function test_/', self::tests()[$class.'.php'] ?? ''), $decision.' names '.$class);
            }
        }
    }

    #[Test]
    public function every_engine_the_owner_names_is_used_the_way_the_page_says(): void
    {
        self::assertSame(1, preg_match('/^31\. REUSE EXISTING PLATFORM ENGINES$(.*?)^32\. /ms', $this->document(self::DIRECTIVE), $asked));
        preg_match_all('/^\* (.+)\.$/m', $asked[1], $engines);
        self::assertGreaterThan(20, count($engines[1]));

        $rows = self::rows($this->part('6. The engines that were there'), 3);
        self::assertSame($engines[1], array_column($rows, 0));

        foreach ($rows as [$engine, , $way]) {
            preg_match_all('/`([^`]+)\.php`/', $way, $steps);
            self::assertGreaterThan(1, count($steps[1]), $engine);

            foreach ($steps[1] as $at => $step) {
                $code = self::withoutItsComments($this->document('backend/app/'.$step.'.php'));

                if (isset($steps[1][$at + 1])) {
                    self::assertMatchesRegularExpression('/\b'.basename($steps[1][$at + 1]).'\b/', $code, $engine.': '.$step.' does not name the next');
                }
            }
        }
    }

    #[Test]
    public function what_one_class_does_for_everybody_is_not_done_again_in_the_center(): void
    {
        [$again, $read, $app] = [[], 0, dirname(__DIR__, 2).'/app/'];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen($app));

            if ($file->getExtension() !== 'php' || preg_match(self::ITS_CODE, $path) !== 1) {
                continue;
            }

            $read++;
            $code = self::withoutItsComments((string) file_get_contents($file->getPathname()));

            foreach (self::DONE_ONCE as $work => [$by, $pattern]) {
                if (preg_match($pattern, $code) === 1) {
                    $again[] = $path.' '.$work.' itself. '.class_basename($by).' does.';
                }
            }
        }

        self::assertGreaterThan(500, $read);
        self::assertSame([], $again);

        foreach (self::DONE_ONCE as [, $pattern, $example]) {
            self::assertMatchesRegularExpression($pattern, $example);
        }
    }

    #[Test]
    public function the_pipeline_reads_the_packages_of_all_three_and_the_whole_history(): void
    {
        $pipeline = $this->document('.github/workflows/ci.yml');

        foreach (['dependencies' => ['composer audit --locked', 'npm audit --audit-level=high', 'isCurrentAffectedByAdvisory'], 'secrets' => ['gitleaks git --redact', 'gitleaks dir --redact']] as $job => $does) {
            self::assertStringContainsString('`'.$job.'`', $this->part('7. What the pipeline looks at'));
            self::assertSame(1, preg_match('/^  '.$job.':$(.*?)(?=^  [a-z-]+:$|\z)/ms', $pipeline, $steps), $job);

            foreach ($does as $step) {
                self::assertStringContainsString($step, $steps[1]);
            }
        }
    }

    /** Merging and deploying are the owner's to order. What runs by itself reads the repository and does no more. */
    #[Test]
    public function the_pipeline_builds_a_release_and_sends_it_nowhere(): void
    {
        self::assertSame(['ci.yml'], array_map(basename(...), glob(base_path('../.github/workflows/*')) ?: []));
        $pipeline = $this->document('.github/workflows/ci.yml');

        self::assertSame(1, substr_count($pipeline, 'permissions:'));
        self::assertMatchesRegularExpression('/^permissions:\n  contents: read\n\n/m', $pipeline);
        self::assertDoesNotMatchRegularExpression('/\bsecrets\.|\bdocker push\b|\bpush: true\b|\bgh (?:release|pr|api)\b|\bgit (?:push|merge)\b/', $pipeline);

        // What a job leaves behind: pictures of the invented world, for some days, from what somebody asks for by itself, page by page, on a telephone or in motion.
        self::assertMatchesRegularExpression("/^  proof-world:\\n    name: .*\\n(?:    [a-z-]+: .*\\n)*    if: github\\.event_name == 'workflow_dispatch' && inputs\\.only == 'proof'\\n/m", $pipeline);
        $left = '';
        foreach (['proof', 'device', 'look'] as $job) {
            self::assertSame(1, preg_match('/^  '.$job.':\n(.*?)(?=^  [a-z][a-z-]*:\n|\z)/ms', $pipeline, $steps), $job);
            self::assertStringContainsString("\n    needs: proof-world\n", $steps[1]);
            // Only after the world somebody asked for by hand: a condition that also held without it would let the job run by itself.
            self::assertMatchesRegularExpression("/^    if: needs\\.proof-world\\.outputs\\.[a-z]+ != '\\[\\]'$/m", $steps[1], $job);
            $left .= $steps[1];
        }
        self::assertSame(substr_count($pipeline, 'upload-artifact'), substr_count($left, 'upload-artifact'));
        self::assertSame(substr_count($left, 'upload-artifact'), preg_match_all('/^          retention-days: [1-5]$/m', $left));

        // And of what: pictures and what was read or measured, never the whole folder, which holds the world and the older release.
        preg_match_all('/uses: actions\/upload-artifact@v4\n        with:\n          name: .*\n          path: (?:\|\n((?:            .*\n)+)|(.*)\n)/', $left, $kept, PREG_SET_ORDER);
        self::assertCount(substr_count($left, 'upload-artifact'), $kept);
        $paths = array_merge(...array_map(static fn (array $one): array => array_map(trim(...), explode("\n", trim($one[1] !== '' ? $one[1] : $one[2]))), $kept));
        self::assertSame(array_map(static fn (string $path): string => '${{ runner.temp }}/'.$path, [
            'home/before*/says', 'home/before*/held', 'home/after/*/says', 'home/after/*/held', 'home/found/*.md',
            'home/before*/pictures', 'home/after/*/pictures', 'home/found/*.jpg', 'home/found/*.png',
            'device/pictures', 'device/*.md', 'device/*.log', 'device/phone.txt',
            'looked',
        ]), $paths);
    }

    private function part(string $heading): string
    {
        self::assertSame(1, preg_match('/^## '.preg_quote($heading, '/').'$(.*?)(?=^## |\z)/ms', $this->document(self::PAGE), $found), "there is no part called {$heading}");

        return $found[1];
    }

    /** @return list<list<string>> the lines of the first table that has so many columns, without its head */
    private static function rows(string $text, int $columns): array
    {
        preg_match_all('/^\| (.*) \|$/m', $text, $lines);
        $rows = array_filter(array_map(static fn (string $line): array => explode(' | ', $line), $lines[1]), static fn (array $row): bool => count($row) === $columns);

        return array_slice(array_values($rows), 1);
    }
}
