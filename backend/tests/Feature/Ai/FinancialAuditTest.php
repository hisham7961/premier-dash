<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\Definitions\AuditTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Sync\Mappers\InvoiceTaxMapper;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Invoice;
use App\Models\InvoiceTax;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The financial audit is arithmetic — §19.
 *
 * *"The Audit Agent validates numerical values, periods, company scope, currency, tax basis,
 * metric definitions, evidence references, data freshness, report consistency… A second LLM
 * agreeing with an answer is not financial verification."*
 *
 * So what is tested here is the arithmetic, not a model's opinion of it. Each check is given a
 * ledger with exactly one defect planted in it and must find that defect and no other; given a
 * ledger with none, it must say so; and given a dataset that was never synchronised, it must
 * say it could not look — which is the distinction an audit exists to make and the one that is
 * easiest to lose, because a check that silently returns nothing reads as a clean verdict.
 *
 * The company boundary is tested too: a defect in a company the reader has no access to is not
 * theirs to see, and an audit that reported it would leak the existence of the other company's
 * books through a count.
 */
final class FinancialAuditTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    private int $connectionId;

    private Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $this->alpha, $this->beta] = $this->seedCompanies();
        $this->connectionId = $connection->id;

        $this->synced(['ledger_lines', 'reconciliations', 'invoices', 'invoice_taxes', 'taxes']);

        $this->partner = Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5001,
            'company_id' => $this->alpha->id,
            'name' => 'Gulf Trading Co',
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    // ─── Entries balance ──────────────────────────────────────────────────────────────────

    #[Test]
    public function a_move_whose_debits_do_not_equal_its_credits_is_found_and_named(): void
    {
        $this->move($this->alpha, 'ENT/2026/0001', '500.000', '500.000');
        $this->move($this->alpha, 'ENT/2026/0002', '400.000', '399.250');

        $result = $this->check('entries_balance');

        self::assertSame(CheckResult::FOUND, $result['status']);
        self::assertSame(1, $result['affected']);
        // Both moves were looked at; one of them was wrong. An audit that reported "1" without
        // "of 2" says nothing about how thorough it was.
        self::assertSame(2, $result['examined']);
        self::assertSame('ENT/2026/0002', $result['evidence'][0]['reference']);
        self::assertSame('0.750000', $result['evidence'][0]['difference']);
        self::assertFalse($result['evidence_capped']);
    }

    #[Test]
    public function a_ledger_that_balances_is_reported_clean_rather_than_silent(): void
    {
        $this->move($this->alpha, 'ENT/2026/0001', '500.000', '500.000');

        $result = $this->check('entries_balance');

        self::assertSame(CheckResult::CLEAN, $result['status']);
        self::assertSame(1, $result['examined']);
        self::assertSame(0, $result['affected']);
    }

    #[Test]
    public function a_defect_in_a_company_this_reader_cannot_see_is_not_in_their_audit(): void
    {
        $this->move($this->beta, 'ENT/2026/0009', '400.000', '399.250');

        // Scoped to alpha, which is this reader's only company and has posted nothing. "Clean" over
        // no entries would be a verdict about books nobody looked at, so it says there were none.
        $result = $this->check('entries_balance');

        self::assertSame(CheckResult::NOT_CHECKED, $result['status']);
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $result['code']);
        self::assertStringNotContainsString('ENT/2026/0009', (string) json_encode($this->report(), JSON_UNESCAPED_SLASHES));
    }

    #[Test]
    public function a_ledger_that_was_never_synchronised_is_not_checked_rather_than_clean(): void
    {
        SyncCheckpoint::query()->where('step_key', 'ledger_lines')->delete();

        $result = $this->check('entries_balance');

        self::assertSame(CheckResult::NOT_CHECKED, $result['status']);
        self::assertStringContainsString('never been synchronised', $result['why']);
    }

    // ─── Reconciliation ───────────────────────────────────────────────────────────────────

    #[Test]
    public function a_line_marked_settled_with_a_residual_left_on_it_is_a_contradiction(): void
    {
        $this->receivable($this->alpha, 'INV/2026/0001', residual: '0', reconciled: true);
        $this->receivable($this->alpha, 'INV/2026/0002', residual: '120.500', reconciled: true);
        $this->receivable($this->alpha, 'INV/2026/0003', residual: '90.000', reconciled: false);

        $result = $this->check('reconciliation_consistency');

        self::assertSame(CheckResult::FOUND, $result['status']);
        self::assertSame(1, $result['affected']);
        self::assertSame(3, $result['examined']);
        self::assertSame('INV/2026/0002', $result['evidence'][0]['reference']);
        self::assertSame('marked settled with a residual', $result['evidence'][0]['contradiction']);
    }

    #[Test]
    public function a_line_matched_in_odoo_but_not_marked_settled_is_the_same_contradiction(): void
    {
        $this->receivable($this->alpha, 'INV/2026/0004', residual: '0', reconciled: false, fullReconcile: 77);

        $result = $this->check('reconciliation_consistency');

        self::assertSame(1, $result['affected']);
        self::assertSame('matched but not marked settled', $result['evidence'][0]['contradiction']);
    }

    // ─── Invoice tax ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_invoice_whose_tax_total_disagrees_with_its_tax_lines_is_found(): void
    {
        $agreeing = $this->invoice($this->alpha, 'INV/2026/0100', tax: '25.000');
        $this->taxLine($agreeing, '25.000');

        $disagreeing = $this->invoice($this->alpha, 'INV/2026/0101', tax: '25.000');
        $this->taxLine($disagreeing, '19.000');

        $result = $this->check('invoice_tax_agreement');

        self::assertSame(1, $result['affected']);
        self::assertSame(2, $result['examined']);
        self::assertSame('INV/2026/0101', $result['evidence'][0]['reference']);
        self::assertSame('25.000000', $result['evidence'][0]['tax_on_document']);
        self::assertSame('19.000000', $result['evidence'][0]['tax_on_lines']);
    }

    /**
     * The row is written by the mapper that writes it in production, not typed in by the test.
     *
     * It used to be typed in, as -25 with a sign of -1, which is a row the mirror never holds: the
     * mapper keeps a credit note's tax positive and lets `sign` carry the direction. The check agreed
     * with the fixture and reported every real credit note that carried tax.
     */
    #[Test]
    public function a_credit_notes_tax_lines_are_compared_the_way_the_mirror_records_them(): void
    {
        $refund = $this->invoice($this->alpha, 'RINV/2026/0001', tax: '25.000', moveType: 'out_refund');

        $record = [
            'id' => 770_001,
            'move_id' => [$refund->odoo_id, 'RINV/2026/0001'],
            'tax_line_id' => [410, 'VAT 5%'],
            // Odoo posts a credit note's tax as a debit.
            'balance' => '25.000000',
            'amount_currency' => '25.000000',
            'tax_base_amount' => '500.000000',
            'write_date' => '2026-01-01 00:00:00',
        ];

        $connection = OdooConnection::query()->findOrFail($this->connectionId);
        $resolver = new ReferenceResolver($this->connectionId);
        $mapper = new InvoiceTaxMapper;
        $mapper->preload([$record], $resolver);

        $row = $mapper->map($record, $connection, $resolver);
        self::assertNotNull($row);
        self::assertSame(-1, $row['sign']);
        InvoiceTax::query()->create($row);

        self::assertSame(CheckResult::CLEAN, $this->check('invoice_tax_agreement')['status']);

        // And one whose line does not match its document is still found.
        InvoiceTax::query()->withoutGlobalScopes()->where('odoo_id', 770_001)->update(['tax_amount' => '20.000']);

        self::assertSame(CheckResult::FOUND, $this->check('invoice_tax_agreement')['status']);
    }

    #[Test]
    public function an_invoice_carrying_tax_with_no_tax_lines_at_all_is_found(): void
    {
        $this->invoice($this->alpha, 'INV/2026/0102', tax: '30.000');

        $result = $this->check('invoice_tax_agreement');

        self::assertSame(1, $result['affected']);
        self::assertSame('0', $result['evidence'][0]['tax_on_lines']);
    }

    // ─── Tax settings ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function tax_recorded_against_a_company_the_owner_marked_unregistered_is_reported(): void
    {
        CompanyTaxSetting::query()->updateOrCreate(
            ['company_id' => $this->alpha->id],
            ['registration_state' => CompanyTaxSetting::NOT_REGISTERED],
        );

        $invoice = $this->invoice($this->alpha, 'INV/2026/0200', tax: '12.000');
        $this->taxLine($invoice, '12.000');

        $result = $this->check('tax_settings_agreement');

        self::assertSame(CheckResult::FOUND, $result['status']);
        // The engine behind this is the Tax Centre's own, so the audit and the Tax screen
        // cannot disagree about what "registered" means.
        self::assertSame('recorded_tax_while_not_registered', $result['evidence'][0]['condition']);
        // It is a setting and not a document, so nothing is offered as the name of one.
        self::assertSame('', $result['evidence'][0]['reference']);
    }

    // ─── Draft and future-dated documents ─────────────────────────────────────────────────

    #[Test]
    public function what_the_figures_exclude_is_counted_rather_than_implied(): void
    {
        $this->invoice($this->alpha, 'INV/2026/0300', tax: '0');
        $this->invoice($this->alpha, 'INV/2026/0301', tax: '0', state: 'draft', total: '880.000');

        $result = $this->check('unposted_documents');

        self::assertSame(1, $result['affected']);
        self::assertSame('INV/2026/0301', $result['evidence'][0]['reference']);
        self::assertSame('880.000000', $result['evidence'][0]['total']);
    }

    #[Test]
    public function a_document_posted_into_a_day_that_has_not_happened_is_reported(): void
    {
        $this->invoice($this->alpha, 'INV/2026/0400', tax: '0');
        $this->invoice(
            $this->alpha,
            'INV/2026/0401',
            tax: '0',
            accountingDate: CarbonImmutable::now()->addDays(3)->toDateString(),
        );

        $result = $this->check('posting_dates');

        self::assertSame(1, $result['affected']);
        self::assertSame('INV/2026/0401', $result['evidence'][0]['reference']);
    }

    // ─── Exchange rates ───────────────────────────────────────────────────────────────────

    #[Test]
    public function a_foreign_currency_day_with_no_rate_is_found_through_the_converter(): void
    {
        $this->invoice($this->alpha, 'INV/2026/0500', tax: '0', currency: 'USD');

        $result = $this->check('exchange_rates_present');

        self::assertSame(CheckResult::FOUND, $result['status']);
        self::assertSame(1, $result['affected']);
        self::assertSame('USD/KWD', $result['evidence'][0]['reference']);
        self::assertSame(1, $result['evidence'][0]['documents']);
    }

    #[Test]
    public function a_period_with_nothing_to_convert_is_not_checked_rather_than_clean(): void
    {
        $this->invoice($this->alpha, 'INV/2026/0501', tax: '0');

        $result = $this->check('exchange_rates_present');

        // Nothing needed a rate, so nothing was verified about rates. Reporting that as clean
        // would let "rates are fine" be said about a period in which rates were never used.
        self::assertSame(CheckResult::NOT_CHECKED, $result['status']);
    }

    // ─── The audit as a whole ─────────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_without_finance_gets_the_checks_they_may_have_and_is_told_the_rest(): void
    {
        $reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], [$this->alpha->id]);

        $report = app(BooksAudit::class)->run($this->scope(), $reader);

        self::assertSame(0, $report['checks_run']);
        self::assertFalse($report['clean']);
        // Named, not swallowed. A reader who may see nothing is told the audit was withheld
        // rather than shown an empty list that reads as a clean verdict.
        self::assertSame(
            array_map(static fn (LedgerCheck $check): string => $check->key(), app(BooksAudit::class)->checks()),
            $report['withheld'],
        );
    }

    /**
     * The seven the engine began with, in their own order and ahead of everything added since: a
     * saved reading of the first row is still a reading of the same question.
     */
    #[Test]
    public function the_first_checks_keep_their_place(): void
    {
        self::assertSame(
            ['entries_balance', 'reconciliation_consistency', 'invoice_tax_agreement',
                'tax_settings_agreement', 'exchange_rates_present', 'posting_dates',
                'unposted_documents'],
            array_slice(array_map(
                static fn (LedgerCheck $check): string => $check->key(),
                app(BooksAudit::class)->checks(),
            ), 0, 7),
        );
    }

    #[Test]
    public function an_audit_over_no_companies_is_never_reported_clean(): void
    {
        $reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW], []);

        $report = app(BooksAudit::class)->run(
            new AuditScope([], DateRange::preset('last_30_days')),
            $reader,
        );

        self::assertFalse($report['clean']);
        self::assertSame(0, $report['checks_run']);

        // Every check this reader holds the permission for, and each with the same reason.
        $permitted = array_filter(
            app(BooksAudit::class)->checks(),
            static fn (LedgerCheck $check): bool => $check->permission() === null
                || $check->permission() === Permissions::FINANCE_VIEW,
        );
        self::assertCount(count($permitted), $report['not_checked']);
        self::assertSame([CheckResult::NO_COMPANY], array_values(array_unique(array_column($report['not_checked'], 'code'))));
    }

    #[Test]
    public function the_tool_returns_a_table_the_clients_already_draw(): void
    {
        $this->move($this->alpha, 'ENT/2026/0002', '400.000', '399.250');

        $payload = $this->tool()->run(['range' => 'last_30_days'], $this->context())->data;

        self::assertFalse($payload['clean']);
        // One journal entry and nothing else in the period. The checks that read entries ran; the
        // ones that read invoices, rates or settlements had nothing to verify and say so
        // separately rather than joining the verdict.
        self::assertGreaterThanOrEqual(1, $payload['checks_run']);
        self::assertContains('exchange_rates_present', array_column($payload['could_not_check'], 'check'));
        self::assertContains('posting_dates', array_column($payload['could_not_check'], 'check'));
        self::assertNotContains('entries_balance', array_column($payload['could_not_check'], 'check'));

        // Shaped the way the analytics engine shapes a grouped result, so the existing table
        // block renders it with nothing new on either client.
        self::assertSame(['check', 'outcome', 'affected', 'examined'], array_column($payload['columns'], 'key'));
        self::assertSame('dimension', $payload['columns'][0]['kind']);
        self::assertSame('metric', $payload['columns'][2]['kind']);

        $first = $payload['rows'][0];
        self::assertSame('Journal entries balance', $first['group']['check']);
        self::assertSame('needs review', $first['group']['outcome']);
        self::assertSame('1', $first['metrics']['affected']['value']);
    }

    #[Test]
    public function the_rule_travels_with_the_finding(): void
    {
        $this->move($this->alpha, 'ENT/2026/0002', '400.000', '399.250');

        $payload = $this->tool()->run([], $this->context())->data;
        $balance = $this->detailFor($payload, 'entries_balance');

        // A reader who disagrees should be able to disagree with the rule, not only with the
        // number — and a model asked "why do you say that" has the rule rather than inventing one.
        self::assertStringContainsString('debits are compared with its credits', $balance['method']);
        self::assertSame('urgent', $balance['severity']);
        self::assertSame(1, $balance['affected']);
    }

    #[Test]
    public function the_counts_are_measurements_and_no_counterparty_is_named(): void
    {
        $this->receivable($this->alpha, 'INV/2026/0002', residual: '120.500', reconciled: true);

        $result = $this->tool()->run([], $this->context());

        self::assertSame(Classification::INTERNAL, $result->classification);
        // The figures ground the model's prose: a count it repeats verifies, one it invents
        // does not.
        self::assertNotSame([], $result->measured());
        // A finding points at a document, a date and an amount. Nothing identifies a customer,
        // which is why this tool's ceiling is internal rather than confidential.
        self::assertStringNotContainsString('Gulf Trading Co', json_encode($result->payload(), JSON_UNESCAPED_UNICODE));
        self::assertSame([], $result->entities);
    }

    #[Test]
    public function a_period_this_installation_does_not_define_is_refused(): void
    {
        $this->expectException(ToolRefused::class);

        $this->tool()->run(['range' => 'since_the_beginning'], $this->context());
    }

    #[Test]
    public function the_audit_tool_is_one_the_application_actually_registers(): void
    {
        self::assertContains('financial_audit', app(ToolRegistry::class)->keys());
    }

    #[Test]
    public function asking_whether_the_books_are_sound_runs_the_checks_and_draws_them(): void
    {
        $this->move($this->alpha, 'ENT/2026/0002', '400.000', '399.250');
        // A second check with something to read. One row is not drawn as a table.
        $this->receivable($this->alpha, 'INV/2026/0002', residual: '0', reconciled: true);
        $this->profile($this->model());

        $user = $this->reader();
        $answer = $this->answerer([
            $this->calls('financial_audit', ['range' => 'last_30_days']),
            $this->says('One journal entry does not balance, by 0.750 KWD.'),
        ])->answer($user, app(CompanyContext::class)->resolve($user), 'Audit the books for last month');

        self::assertTrue($answer->wasAnswered());
        // The classifier sent it to the Audit specialist rather than the generalist.
        self::assertSame('audit', $answer->task?->task);
        self::assertSame('audit', $answer->task?->agent->key);

        // The verdict the reader sees is the application's table, drawn by the existing block
        // vocabulary, beside whatever the model wrote about it. The two are told apart because
        // one is a block the server built and the other is prose.
        $table = $this->blockOfType($answer, Block::TABLE);
        self::assertNotNull($table);
        self::assertSame(['check', 'outcome', 'affected', 'examined'], array_column($table['columns'], 'key'));
        self::assertSame('Journal entries balance', $table['rows'][0]['check']);
        self::assertSame('needs review', $table['rows'][0]['outcome']);
    }

    #[Test]
    public function a_model_that_declares_the_books_clean_without_checking_grounds_nothing(): void
    {
        $this->move($this->alpha, 'ENT/2026/0002', '400.000', '399.250');
        $this->profile($this->model());

        $user = $this->reader();
        $answer = $this->answerer([
            $this->says('I have audited the ledger and everything balances: 4,120 entries worth 1,284,500.750 KWD, no exceptions.'),
        ])->answer($user, app(CompanyContext::class)->resolve($user), 'Audit the books for last month');

        // No check ran, so there is no verdict to draw — and the figures in that sentence were
        // measured by nothing, which the answer's own figure check says in a note.
        self::assertNull($this->blockOfType($answer, Block::TABLE));
        self::assertSame([], $answer->sources);
        self::assertNotNull($this->blockOfType($answer, Block::NOTE));
    }

    // ─── Scaffolding ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    private function blockOfType(Answer $answer, string $type): ?array
    {
        foreach ($answer->rendered() as $block) {
            if (($block['type'] ?? null) === $type) {
                return $block;
            }
        }

        return null;
    }

    /** @param list<array<string, mixed>> $replies */
    private function answerer(array $replies): Answerer
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $http = new Factory;
        $http->fake([
            '127.0.0.1:4000/*' => $http->sequence(
                array_map(static fn (array $body) => $http->response($body, 200), $replies),
            ),
        ]);

        return new Answerer(
            new Router,
            app(BudgetKeeper::class),
            new AiChat($http),
            app(ToolRegistry::class),
            new TaskClassifier,
        );
    }

    /** @return array<string, mixed> */
    private function says(string $content): array
    {
        return [
            'id' => 'chatcmpl-'.substr(md5($content), 0, 8),
            'object' => 'chat.completion',
            'model' => 'test-model',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => $content],
                'finish_reason' => 'stop',
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function calls(string $name, array $arguments): array
    {
        return [
            'id' => 'chatcmpl-tool',
            'object' => 'chat.completion',
            'model' => 'test-model',
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => $name, 'arguments' => json_encode($arguments)],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
        ];
    }

    private function model(): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => 'p1',
            'name' => 'Provider',
            'name_ar' => 'مزوّد',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'test-model',
            'name' => 'Test model',
            'name_ar' => 'نموذج',
            'supports_tools' => true,
            'supports_json' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
            'is_enabled' => true,
        ]);
    }

    private function profile(AiModel $model): void
    {
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ]);

        AiRoutingStep::query()->create([
            'ai_routing_profile_id' => $profile->id,
            'ai_model_id' => $model->id,
            'position' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return app(BooksAudit::class)->run($this->scope(), $this->reader());
    }

    /** @return array<string, mixed> */
    private function check(string $key): array
    {
        $report = $this->report();

        foreach ($report['findings'] as $finding) {
            if ($finding['check'] === $key) {
                return $finding;
            }
        }

        foreach ($report['not_checked'] as $skipped) {
            if ($skipped['check'] === $key) {
                return ['status' => CheckResult::NOT_CHECKED, 'why' => $skipped['reason'], 'code' => $skipped['code']];
            }
        }

        self::fail('No check named '.$key.' ran or was reported.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function detailFor(array $payload, string $key): array
    {
        foreach ($payload['findings'] as $finding) {
            if ($finding['check'] === $key) {
                return $finding;
            }
        }

        self::fail('No detail for '.$key.'.');
    }

    private function scope(): AuditScope
    {
        return new AuditScope([$this->alpha->id], DateRange::preset('last_30_days'));
    }

    private function reader(): User
    {
        return $this->userWith(
            [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
            [$this->alpha->id],
        );
    }

    private function tool(): AuditTool
    {
        return app(AuditTool::class);
    }

    private function context(): ToolContext
    {
        $user = $this->reader();

        return new ToolContext($user, app(CompanyContext::class)->resolve($user), 'en');
    }

    /** @param list<string> $steps */
    private function synced(array $steps): void
    {
        foreach ($steps as $step) {
            SyncCheckpoint::query()->updateOrCreate(
                [
                    'odoo_connection_id' => $this->connectionId,
                    'company_id' => $this->alpha->id,
                    'step_key' => $step,
                ],
                ['model' => $step, 'last_success_at' => now()->subMinutes(10)],
            );
        }
    }

    private function move(Company $company, string $name, string $debit, string $credit): void
    {
        $odooId = crc32($name) % 100000;
        $date = CarbonImmutable::now()->subDays(5)->toDateString();

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => $debit,
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);

        foreach ([[1, $debit, '0'], [2, '0', $credit]] as [$index, $d, $c]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId * 100 + $index,
                'company_id' => $company->id,
                'move_odoo_id' => $odooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_type' => $index === 1 ? 'asset_cash' : 'income',
                'internal_group' => $index === 1 ? 'asset' : 'income',
                'journal_type' => 'bank',
                'date' => $date,
                'debit' => $d,
                'credit' => $c,
                'balance' => bcsub($d, $c, 6),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }

    private function receivable(
        Company $company,
        string $name,
        string $residual,
        bool $reconciled,
        ?int $fullReconcile = null,
    ): void {
        $odooId = crc32($name) % 100000;

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'move_odoo_id' => $odooId,
            'move_name' => $name,
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'account_type' => AccountingEntryLine::RECEIVABLE_TYPE,
            'internal_group' => 'asset',
            'journal_type' => 'sale',
            'date' => CarbonImmutable::now()->subDays(4)->toDateString(),
            'debit' => '500.000',
            'credit' => '0',
            'balance' => '500.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => $residual,
            'reconciled' => $reconciled,
            'full_reconcile_odoo_id' => $fullReconcile,
        ]);
    }

    private function invoice(
        Company $company,
        string $name,
        string $tax,
        string $state = 'posted',
        string $moveType = 'out_invoice',
        string $currency = 'KWD',
        string $total = '500.000',
        ?string $accountingDate = null,
    ): Invoice {
        $odooId = crc32($name) % 100000;
        $date = CarbonImmutable::now()->subDays(6)->toDateString();

        $partner = $this->partner;

        return Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => $name,
            'move_type' => $moveType,
            'state' => $state,
            'payment_state' => 'not_paid',
            'partner_id' => $partner->id,
            'partner_odoo_id' => $partner->odoo_id,
            'partner_name' => $partner->name,
            'invoice_date' => $date,
            'date' => $accountingDate ?? $date,
            'currency_code' => $currency,
            'amount_untaxed' => $total,
            'amount_tax' => $tax,
            'amount_total' => $total,
            'amount_residual' => $total,
            'amount_untaxed_signed' => $total,
            'amount_total_signed' => $total,
            'amount_residual_signed' => $total,
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
        ]);
    }

    private function taxLine(Invoice $invoice, string $amount, int $sign = 1): void
    {
        InvoiceTax::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $invoice->odoo_id * 10 + 1,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $invoice->odoo_id,
            'company_id' => $invoice->company_id,
            'name' => 'VAT 5%',
            'base_amount_company' => '500.000',
            'tax_amount_company' => $amount,
            'tax_amount' => $amount,
            'currency_code' => $invoice->currency_code,
            'company_currency_code' => 'KWD',
            'move_type' => $invoice->move_type,
            'move_state' => $invoice->state,
            'invoice_date' => $invoice->invoice_date,
            'sign' => $sign,
            'synced_at' => now(),
        ]);
    }
}
