<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Gateway\ChatClient;
use App\Domain\Ai\Research\ChangeExplainer;
use App\Domain\Ai\Research\ClauseWriter;
use App\Domain\Ai\Research\PublicPageTranslator;
use App\Domain\Ai\Research\PublicWebSearch;
use App\Domain\Ai\Research\RuleDrafter;
use App\Domain\Ai\Verification\ModelVerifier;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Reporting\ReportWriter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheLegalCode;

/**
 * The legal centre uses what the platform has and keeps no copy of it.
 *
 * A second converter, a second trail or a second way to ask the model is right on the day it is written,
 * and drifts from the first on the day either is changed. Two things give a copy away, and both are looked
 * for: the name of a shared class with a word in front of it or a number behind, and work that only the
 * shared class may do.
 *
 * `OneDocumentPipelineTest` asks the same of files somebody uploads, `FilesLeaveByOneDoorTest` of files
 * somebody takes away, `LegalMonitoringBoundaryTest` of notices and `ComplianceModuleReuseTest` of the
 * nineteen modules one by one.
 */
final class SharedServicesAreNotCopiedTest extends TestCase
{
    use ReadsTheLegalCode;

    /** @var array<string, string> classes of the centre that share a name with one outside it, and what they are about instead */
    private const ALIKE_IN_NAME = [
        'ComplianceScore' => 'what the duties of a company come to; the other is what the parts of a strategic judgement weigh',
        'Dealings' => 'what a rule asks about trade, out of the books of one entity; the other is what the companies of a group have with each other',
        'Decision' => 'what came of one question about a transaction across a border; the other is an owner\'s about a purchase',
        'DecisionDesk' => 'what a guardrail turned down and who may override it; the other holds the questions the board is asked',
        'Duties' => 'a step of the legal officer\'s round; the other is one part of an answer the executives give together',
        'Figures' => 'the dates and sums read out of a letter, to be compared; the other writes a measured value',
        'Finding' => 'a clause found in a contract, and a record a guardrail looked at; the other is a fault in the data',
        'Gap' => 'what a legal profile lacks before a rule can be asked; the other is what a strategic profile leaves open',
        'Inbox' => 'papers and duties that wait for one person in the legal centre; the other gathers what waits in every part of the strategic one',
        'LayoutRules' => 'what can be built in the house of an office; the other finds the layout of a paper',
        'LeadTime' => 'how long before a day somebody is told of it; the other is how long a supplier takes',
        'LegalEvidenceCoverage' => 'duties nothing on file shows to be met; the other is posted documents without a paper',
        'LegalPages' => 'the pages of the centre in the menu; the other turns the pages of an answer of a provider',
        'LegalReadiness' => 'what the quality page asks of the legal registers; the other is whether a profile says enough for a purpose',
        'LegalReference' => 'one thing the compliance center holds, with its title and address; the other names one thing at a source by its key',
        'LegalScenarioDefinition' => 'the legal half of a scenario, in the one table both halves are kept in',
        'LegalScenarioLibrary' => 'the only writer of that half',
        'LegalSearch' => 'the records of the centre in the one search box; the other finds a thing of a company by what a source calls it',
        'LegalStanding' => 'the answer of the law to a question of strategy, through its port; the other is what a statement rests on',
        'LegalTextReader' => 'binds the one set of readers for a text an authority published; it reads nothing itself',
        'OwnStatements' => 'the statements of a company that keeps its books without Odoo; the other is what a file of a bank holds',
        'PolicyReader' => 'the guardrails in force; the other is when stock is bought again',
        'Refusal' => 'the sentence for a reason code; the other is the shape of the answer that carries it',
        'RelatedParties' => 'whom an entity\'s own people declared; the other is what the books say of a company',
        'ReportColumn' => 'a column of a register somebody reports on; the other is a column of a file',
        'Risks' => 'the same two as `Duties`, about the register of risks',
        'ScenarioComparison' => 'two situations put to the same rules; the other is several suppositions about cash',
        'SearchHit' => 'a record of the centre somebody searched for; the other is a public page a search service named',
        'Statement' => 'what stands behind a change to a record; the other is a financial statement',
        'WhatChanged' => 'what is new in the law for one entity; the other is what a decision rested on and says something else now',
    ];

    /**
     * Work that one class does for everybody: whose it is, what doing it again would look like, and an
     * example of that.
     *
     * @var array<string, array{0: class-string, 1: string, 2: string}>
     */
    private const DONE_ONCE = [
        'turns one currency into another' => [
            CurrencyConverter::class, '/\bcurrency_rates?\b|\bCurrencyRate(?:Day)?::/', 'DB::table("currency_rates")->where("date", $on)->value("rate");',
        ],
        'writes on the audit trail' => [
            AuditLogger::class, '/\bAuditLog::(?:query\(\)[^;]*->)?(?:create|forceCreate|insert|update|delete)\(|\bnew AuditLog\b/', 'AuditLog::query()->create(["action" => "legal.risk.opened"]);',
        ],
        'records an approval' => [
            ApprovalGate::class, '/\bApproval::(?:query\(\)[^;]*->)?(?:create|forceCreate|insert)\(|\bnew Approval\b/', 'Approval::query()->create(["operation" => $operation]);',
        ],
        'writes a file somebody takes away' => [
            ReportWriter::class, '/\bfputcsv\(|OpenSpout\\\\Writer|PhpSpreadsheet|Browsershot|\b(?:Dompdf|Mpdf|TCPDF)\b/', 'fputcsv($handle, $row);',
        ],
        'asks a language model' => [
            ChatClient::class, '/\bApp\\\\Domain\\\\Ai\\\\Gateway\\\\(?!AiGateway\b)|chat\/completions|\bapi\.(?:openai|anthropic)\b/', 'use App\Domain\Ai\Gateway\ChatClient;',
        ],
    ];

    #[Test]
    public function no_class_of_the_centre_is_another_version_of_a_shared_one(): void
    {
        [$its, $shared] = self::classes();
        self::assertGreaterThan(600, count($its));
        self::assertGreaterThan(500, count($shared));

        $alike = array_values(array_filter(array_keys($its), static fn (string $name): bool => self::isLike($name, $shared)));
        sort($alike);

        self::assertSame(array_keys(self::ALIKE_IN_NAME), $alike, implode("\n", [
            'A class of the centre carries the name of a shared one. If it does the same work, extend the shared',
            'class and keep its callers. If it is about something else, a clearer name is better than a line here.',
        ]));
    }

    #[Test]
    public function a_copy_is_recognised_by_its_name(): void
    {
        $shared = ['OdooClient' => true, 'Money' => true, 'NotificationEngine' => true, 'TaskTrail' => true];

        foreach (['LegalOdooClient', 'LegalMoney', 'LegalNotificationEngine', 'ComplianceTaskTrail', 'MoneyV2', 'NotificationEngine2', 'NewTaskTrail', 'Money'] as $copy) {
            self::assertTrue(self::isLike($copy, $shared), $copy);
        }

        foreach (['LegalEntityDirectory', 'ApprovalOperation', 'LegalCostRegister'] as $own) {
            self::assertFalse(self::isLike($own, $shared), $own);
        }
    }

    #[Test]
    public function what_one_class_does_for_everybody_is_not_done_again_in_the_centre(): void
    {
        $again = [];

        foreach (self::DONE_ONCE as $work => [$by, $pattern, $example]) {
            // A pattern that could not find its own example would find nothing anywhere.
            self::assertMatchesRegularExpression($pattern, $example);

            foreach (self::legalCode() as $path => $code) {
                if (preg_match($pattern, $code) === 1) {
                    $again[] = $path.' '.$work.' itself. '.class_basename($by).' does.';
                }
            }
        }

        self::assertSame([], $again);
    }

    /**
     * One way to ask the model, so one place that decides what may leave, what it may cost and what is
     * kept of it. The specialist for law is a line in the register of specialists, and its tools are tools
     * like the others: a second conversation, or a table of its own for one, would escape all three.
     */
    #[Test]
    public function the_model_is_asked_in_three_places_and_keeps_no_table_of_the_centres(): void
    {
        $asking = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::app(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen(self::app()));

            if ($file->getExtension() === 'php' && ! str_starts_with($path, 'Domain/Ai/Gateway/')
                && preg_match('/\bprivate (?:readonly )?AiChat\b|\bAiChat::class\b|\bAiChat \$/', self::withoutItsComments((string) file_get_contents($file->getPathname()))) === 1) {
                $asking[] = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $path);
            }
        }

        self::assertEqualsCanonicalizing([Answerer::class, ChangeExplainer::class, ClauseWriter::class, PublicPageTranslator::class, PublicWebSearch::class, RuleDrafter::class, ModelVerifier::class, StrategyWriter::class], array_values(array_diff($asking, ['App\Providers\AppServiceProvider'])));

        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $migration) {
            if (basename($migration) >= '2026_12_30_090000') {
                self::assertDoesNotMatchRegularExpression('/Schema::create\(\s*[\'"]ai_/', (string) file_get_contents($migration), basename($migration).' gives the assistant a table of its own for the centre');
            }
        }
    }

    // ------------------------------------------------------------------ the reading

    /** @param  array<string, mixed>  $shared */
    private static function isLike(string $name, array $shared): bool
    {
        $bare = (string) preg_replace('/^(?:Legal|Compliance|Regulatory|Statutory|New|Own)(?=[A-Z])/', '', $name);
        $unnumbered = (string) preg_replace('/(?:V?\d+|New|Copy|Legal|Compliance)$/', '', $name);

        return isset($shared[$name]) || isset($shared[$bare]) || isset($shared[$unnumbered]);
    }

    /** @return array{0: array<string, string>, 1: array<string, string>} the centre's own classes and the shared ones, path by short name */
    private static function classes(): array
    {
        $its = [];
        $shared = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::app(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen(self::app()));
            $name = $file->getBasename('.php');

            // An address and a table are named after what they are about, and a mirror of either is no copy.
            if ($file->getExtension() !== 'php' || preg_match('#^(?:Models|Http/Controllers)/#', $path) === 1) {
                continue;
            }

            if (preg_match(self::ITS_OWN, $path) === 1 || preg_match('/^(?:Legal|Compliance|Regulatory)[A-Z]/', $name) === 1) {
                $its[$name] = $path;
            } else {
                $shared[$name] = $path;
            }
        }

        return [$its, $shared];
    }

    private static function app(): string
    {
        return dirname(__DIR__, 2).'/app/';
    }
}
