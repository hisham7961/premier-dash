<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingReopening;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Closing\LedgerReview;
use App\Domain\Legal\Closing\NoLedgerReview;
use App\Domain\Legal\LegalFactKey;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * What holds a close back, and what a sign-off is bound to — V4 §12.
 *
 * Two properties are worth more than the feature and are what this file is mostly about.
 *
 * **A close is never presented as complete while a blocking item is unresolved.** The adversarial
 * form of that is the test which completes *every* declared item and still expects a blocked close,
 * because no reconciliation check has run. A test that only checked "an outstanding item blocks it"
 * would pass against an implementation that stopped looking once the checklist was green.
 *
 * **Unknown never reads as clear.** `BooksAudit` computes `clean` as `$ran > 0 && $found === []`,
 * so a run over nothing is not clean — and the readiness has to treat `checks_run === 0` as its own
 * named reason rather than as an empty findings list. The stub below returns exactly the shape
 * `BooksAudit::run()` returns, so the test exercises the contract the real adapter will satisfy
 * rather than a convenience shape.
 */
final class ClosingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private Jurisdiction $jurisdiction;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->company = $first;
        $this->other = $second;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->entity = $this->linkedEntity();
        $this->recordFiscalPeriod($this->entity, 4, 1);
    }

    #[Test]
    public function a_new_period_pins_the_anchor_that_resolved_it(): void
    {
        $period = $this->openQuarter();

        self::assertSame(ClosingScope::QUARTER, $period->scope);
        self::assertSame('2026-10-01', $period->period_start?->toDateString());
        self::assertSame('2026-12-31', $period->period_end?->toDateString());
        self::assertSame('FY2026-Q3', $period->label);
        // Pinned, so a fiscal fact superseded next year cannot silently re-span a reviewed close.
        self::assertSame(4, $period->fiscal_year_start_month);
        self::assertSame(1, $period->fiscal_year_start_day);
        self::assertSame(ClosingLifecycle::OPEN, $period->status);
    }

    #[Test]
    public function opening_the_same_span_twice_returns_the_one_period(): void
    {
        $first = $this->openQuarter();
        $second = $this->openQuarter();

        self::assertSame((int) $first->id, (int) $second->id);
        self::assertSame(1, ClosingPeriod::query()->count());
    }

    /**
     * Where no fiscal period is recorded, a quarter and a year are refused and a month is not.
     *
     * The refusal names the fact that is missing, so the owner is told what to record rather than
     * handed a span nobody chose. §1: a fiscal year assumed to begin in January is an invented
     * filing window.
     */
    #[Test]
    public function a_company_with_no_recorded_fiscal_period_cannot_open_a_quarter_or_a_year(): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->delete();

        foreach ([ClosingScope::QUARTER, ClosingScope::YEAR] as $scope) {
            [$period, $problems] = $this->workspace()->open(
                $this->company,
                $scope,
                CarbonImmutable::parse('2026-11-15'),
                $this->closer(),
            );

            self::assertNull($period, $scope.' was opened with no anchor');
            self::assertSame(['missing:fiscal_period_fact'], $problems);
        }

        [$month] = $this->workspace()->open(
            $this->company,
            ClosingScope::MONTH,
            CarbonImmutable::parse('2026-11-15'),
            $this->closer(),
        );

        self::assertInstanceOf(ClosingPeriod::class, $month);
        self::assertNull($month->fiscal_year_start_month);
        self::assertSame('2026-11', $month->label);
    }

    #[Test]
    public function a_new_period_is_blocked_by_every_declared_item_and_by_checks_that_never_ran(): void
    {
        $period = $this->openMonth();

        $readiness = (new ClosingReadiness(new NoLedgerReview))->for($period);

        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);

        $reasons = array_column($readiness['holding_the_close'], 'reason');
        $subjects = array_column($readiness['holding_the_close'], 'subject');

        foreach (array_keys(ChecklistRegistry::forScope(ClosingScope::MONTH)) as $key) {
            self::assertContains($key, $subjects, $key.' does not hold the close back');
        }

        // The point: an unconfigured check source holds the close back by name. Not an empty
        // findings list, which reads as reassurance.
        self::assertContains('reconciliation_not_checked', $reasons);

        // Every reason is named in both languages, because the owner reads one of them.
        foreach ($readiness['holding_the_close'] as $hold) {
            self::assertNotSame('', trim((string) $hold['detail']));
            self::assertNotSame('', trim((string) $hold['detail_ar']));
        }
    }

    /**
     * The adversarial one. Every declared item complete, and the close is still blocked.
     *
     * An implementation that stopped at the checklist would pass every other test in this file and
     * fail this one, which is why it is here: §35's "incomplete evidence is not confirmed
     * compliance" is a statement about the checks nobody ran, not about the boxes somebody ticked.
     */
    #[Test]
    public function completing_every_blocking_item_does_not_make_a_close_ready_while_no_check_has_run(): void
    {
        $period = $this->openMonth();
        $this->completeEveryItem($period);

        $readiness = (new ClosingReadiness(new NoLedgerReview))->for($period);

        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);
        self::assertSame(
            ['reconciliation_not_checked'],
            array_values(array_unique(array_column($readiness['holding_the_close'], 'reason'))),
        );
        self::assertFalse($readiness['reconciliation']['clean']);
        self::assertSame(0, $readiness['reconciliation']['checks_run']);
    }

    /**
     * A ledger source that ran nothing and found nothing is not a clean ledger.
     *
     * The shape is `BooksAudit::run()`'s, with seven checks in `not_checked` and none run — the
     * state of a mirror that was never synchronised. A close reading this as reconciled would be
     * reporting an agreement nobody tested.
     */
    #[Test]
    public function a_check_that_did_not_run_is_never_counted_as_clean(): void
    {
        $period = $this->openMonth();
        $this->completeEveryItem($period);

        $readiness = (new ClosingReadiness($this->ledgerThat(
            clean: false,
            checksRun: 0,
            notChecked: [['key' => 'entries_balance', 'label' => 'Never synchronised', 'label_ar' => 'لم تُزامَن قط']],
        )))->for($period);

        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);
        self::assertContains('reconciliation_not_checked', array_column($readiness['holding_the_close'], 'reason'));
        self::assertContains('entries_balance', array_column($readiness['holding_the_close'], 'subject'));
    }

    #[Test]
    public function a_finding_holds_the_close_back_and_names_the_check_that_found_it(): void
    {
        $period = $this->openMonth();
        $this->completeEveryItem($period);

        $readiness = (new ClosingReadiness($this->ledgerThat(
            clean: false,
            checksRun: 7,
            findings: [['key' => 'invoice_tax_agreement', 'label' => 'Three documents disagree with their own tax lines', 'label_ar' => 'ثلاثة مستندات تخالف بنود ضريبتها']],
        )))->for($period);

        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);
        self::assertSame(['reconciliation_finding'], array_column($readiness['holding_the_close'], 'reason'));
        self::assertSame(['invoice_tax_agreement'], array_column($readiness['holding_the_close'], 'subject'));
    }

    #[Test]
    public function a_complete_checklist_and_a_clean_ledger_reach_ready_for_review(): void
    {
        $period = $this->openMonth();
        $this->completeEveryItem($period);

        $readiness = (new ClosingReadiness($this->ledgerThat(clean: true, checksRun: 7)))->for($period);

        self::assertSame(ClosingReadiness::READY_FOR_REVIEW, $readiness['state']);
        self::assertSame([], $readiness['holding_the_close']);
    }

    #[Test]
    public function an_unanswered_blocking_entry_holds_the_close_and_answering_it_releases_the_close(): void
    {
        $period = $this->openMonth();
        $this->completeEveryItem($period);

        [$blocker, $problems] = $this->workspace()->raise($period, [
            'subject' => 'The November bank statement',
            'subject_ar' => 'كشف البنك لشهر نوفمبر',
            'affects' => 'Every liquidity movement in the period',
            'affects_ar' => 'كل حركة سيولة خلال الفترة',
            'requested_from' => 'The bank',
            'due_on' => '2026-12-10',
        ], $this->closer());

        self::assertSame([], $problems);
        self::assertInstanceOf(ClosingBlocker::class, $blocker);
        // Blocking unless somebody deliberately says otherwise — the safe reading is the default.
        self::assertTrue($blocker->blocking);

        $ledger = $this->ledgerThat(clean: true, checksRun: 7);

        $readiness = (new ClosingReadiness($ledger))->for($period->fresh() ?? $period);
        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);
        self::assertSame(['missing_data_unanswered'], array_column($readiness['holding_the_close'], 'reason'));

        [, $settleProblems] = $this->workspace()->settle(
            $blocker,
            ClosingBlocker::ANSWERED,
            $this->closer(),
            'The statement arrived and the reconciliation was posted.',
        );

        self::assertSame([], $settleProblems);

        $readiness = (new ClosingReadiness($ledger))->for($period->fresh() ?? $period);
        self::assertSame(ClosingReadiness::READY_FOR_REVIEW, $readiness['state']);
    }

    /**
     * An entry cannot be marked answered with nothing behind it.
     *
     * The move this guards against is the one that turns a blocked close into a ready one: clear
     * the blocking entry, say nothing, and the close goes green.
     */
    #[Test]
    public function an_entry_cannot_be_answered_without_an_answer(): void
    {
        $period = $this->openMonth();

        [$blocker] = $this->workspace()->raise($period, $this->blockerAttributes(), $this->closer());
        self::assertInstanceOf(ClosingBlocker::class, $blocker);

        [$row, $problems] = $this->workspace()->settle($blocker, ClosingBlocker::ANSWERED, $this->closer(), '   ');

        self::assertNull($row);
        self::assertSame(['missing:answer'], $problems);
        self::assertSame(ClosingBlocker::OPEN, $blocker->fresh()?->status);
    }

    /**
     * The register holds no amount, so a missing figure cannot be rendered as nought.
     *
     * Asserted against the database rather than against a presenter: R12.7's acceptance is that a
     * missing amount is never rendered as 0, and the only way to make that true of the schema is to
     * hold no amount at all.
     */
    #[Test]
    public function the_missing_data_register_holds_no_amount_column(): void
    {
        $columns = Schema::getColumnListing('legal_closing_blockers');

        foreach ($columns as $column) {
            self::assertStringNotContainsString('amount', $column, 'the register holds an amount column');
            self::assertStringNotContainsString('value', $column, 'the register holds a value column');
        }
    }

    /** R12.19: a closing table says nothing about belonging to Odoo. */
    #[Test]
    public function every_closing_table_belongs_to_a_company_and_none_of_them_to_odoo(): void
    {
        // Read from the database, so a table added later is held to it without anybody remembering to.
        $tables = array_column(DB::select(
            "select table_name from information_schema.tables where table_schema = 'public' and table_name like 'legal\\_closing\\_%'",
        ), 'table_name');
        $models = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $models[(new $class)->getTable()] = $class;
            }
        }

        self::assertGreaterThanOrEqual(6, count($tables));

        foreach ([...$tables, 'calculation_artifacts'] as $table) {
            foreach (['odoo_connection_id', 'odoo_id', 'synced_at'] as $column) {
                self::assertFalse(
                    Schema::hasColumn($table, $column),
                    $table.' carries '.$column.', which is what marks a row as Odoo\'s',
                );
            }

            // A company's, or the own books of an entity that has none, and the database refuses a row of neither.
            self::assertTrue(Schema::hasColumns($table, ['company_id', 'legal_entity_id']), $table.' cannot say whose books it is of');
            self::assertSame(1, DB::table('pg_constraint')->whereRaw('conrelid = ?::regclass', [$table])
                ->whereRaw("pg_get_constraintdef(oid) = 'CHECK ((num_nonnulls(company_id, legal_entity_id) = 1))'")->count(), $table.' may be written without either');
            self::assertSame(
                [CompanyScoped::class, KeptOverOneBook::class],
                array_values(array_intersect([CompanyScoped::class, KeptOverOneBook::class], class_uses_recursive($models[$table] ?? ''))),
                $table.' is read without its books',
            );
        }
    }

    #[Test]
    public function an_item_cannot_be_completed_by_a_reader_lacking_that_items_permission(): void
    {
        $period = $this->openMonth();

        // May prepare the books and holds the company, and not `finance.view_tax`. The tax item costs
        // what tax costs on every other screen.
        $reader = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING],
            [(int) $this->company->id],
        );
        $this->resolveScopesFor($reader);

        [$row, $problems] = $this->workspace()->complete($period, 'tax_lines_reviewed', $reader);

        self::assertNull($row);
        self::assertSame(['not_permitted'], $problems);
    }

    #[Test]
    public function an_item_that_this_scope_does_not_declare_is_refused(): void
    {
        $period = $this->openMonth();

        // An annual item against a monthly close. It would otherwise be stored and then be
        // invisible on the screen that lists the month's items.
        [$row, $problems] = $this->workspace()->complete($period, 'stock_count_recorded', $this->closer());

        self::assertNull($row);
        self::assertSame(['unknown:item_key'], $problems);
    }

    /** §29: a period of a company this reader does not hold is not writable, and says nothing more. */
    #[Test]
    public function a_period_of_another_company_is_not_writable(): void
    {
        $period = $this->openMonth();

        $stranger = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING, Permissions::FINANCE_VIEW],
            [(int) $this->other->id],
        );
        $this->resolveScopesFor($stranger);

        [$row, $problems] = $this->workspace()->complete($period, 'exchange_rates_recorded', $stranger);

        self::assertNull($row);
        self::assertContains('unknown:company', $problems);
    }

    // ── The two stages ────────────────────────────────────────────────────────────────

    #[Test]
    public function an_approval_cannot_be_requested_before_a_review_is_standing(): void
    {
        $period = $this->readyPeriod();
        $workspace = $this->workspace($this->ledgerThat(clean: true, checksRun: 7));

        // Straight to approval, with nothing reviewed.
        [$approval, $problems] = $workspace->requestStage($period, ClosingApproval::APPROVE, $this->approver());

        self::assertNull($approval);
        self::assertContains('review_not_standing', $problems);
        self::assertContains('not_in_review', $problems);
    }

    #[Test]
    public function a_blocked_period_cannot_be_sent_for_approval_but_can_be_sent_for_review(): void
    {
        $period = $this->openMonth();
        $workspace = $this->workspace();

        [$review, $reviewProblems] = $workspace->requestStage($period, ClosingApproval::REVIEW, $this->closer());

        self::assertInstanceOf(Approval::class, $review);
        self::assertSame([], $reviewProblems);

        [$approval, $problems] = $workspace->requestStage($period, ClosingApproval::APPROVE, $this->approver());

        self::assertNull($approval);
        self::assertContains('blocked', $problems);
    }

    #[Test]
    public function the_two_stages_in_order_reach_an_approved_close(): void
    {
        [$period, $workspace] = $this->reviewedPeriod();

        [$approval, $problems] = $workspace->requestStage($period, ClosingApproval::APPROVE, $this->approver());

        self::assertInstanceOf(Approval::class, $approval);
        self::assertSame([], $problems);

        $this->decide($approval, $this->secondApprover());

        // The decision is the act. A second step to say so would be a second place to forget it.
        $moved = $period->fresh();
        self::assertInstanceOf(ClosingPeriod::class, $moved);
        self::assertSame(ClosingLifecycle::APPROVED, $moved->status);

        $readiness = (new ClosingReadiness($this->ledgerThat(clean: true, checksRun: 7)))->for($moved);

        self::assertSame(ClosingReadiness::APPROVAL_RECORDED, $readiness['state']);
        self::assertNotNull($readiness['approval']['standing']);
        self::assertTrue($readiness['approval']['standing']['binds_current_state']);
    }

    /**
     * The lifecycle column is not a second, cheaper way to say a close was signed off.
     *
     * Without this guard anybody holding the obligation key could set `status` to `approved` beside
     * an approval row nobody had decided, and every screen reading the column would show a signed
     * close.
     */
    #[Test]
    public function a_period_cannot_be_marked_approved_without_a_standing_approval(): void
    {
        [$period, $workspace] = $this->reviewedPeriod();

        [$row, $problems] = $workspace->moveTo($period, ClosingLifecycle::APPROVED, $this->approver());

        self::assertNull($row);
        self::assertSame(['approval_not_standing'], $problems);
    }

    /**
     * R12.11: a review recorded against one period state does not survive a change to that state.
     *
     * The change here is the quietest one available — a single checklist completion withdrawn —
     * and it is enough, because the review is bound to the digest of the state and not to the
     * period's id.
     */
    #[Test]
    public function a_review_does_not_survive_a_change_to_the_state_it_was_recorded_against(): void
    {
        [$period, $workspace] = $this->reviewedPeriod();

        $ledger = $this->ledgerThat(clean: true, checksRun: 7);
        $before = (new ClosingReadiness($ledger))->for($period);
        self::assertSame(ClosingReadiness::REVIEW_RECORDED, $before['state']);

        [$done, $problems] = $workspace->uncomplete($period, 'exchange_rates_recorded', $this->closer());
        self::assertTrue($done, implode(',', $problems));

        $after = (new ClosingReadiness($ledger))->for($period->fresh() ?? $period);

        /*
         * `approval_invalidated` rather than `blocked`, and the distinction is deliberate: a reader
         * is owed the difference between "nobody has signed this off" and "this was signed off and
         * the ground moved under it". The item is outstanding again — `holding_the_close` says so —
         * and the review is still on the chain, kept and marked as no longer binding this state.
         * Nothing was deleted, which §12 requires in as many words.
         */
        self::assertSame(ClosingReadiness::APPROVAL_INVALIDATED, $after['state']);
        self::assertSame(
            ['checklist_item_outstanding'],
            array_column($after['holding_the_close'], 'reason'),
        );
        self::assertNull($after['approval']['standing']);
        self::assertTrue($after['approval']['invalidated']);
        self::assertCount(1, $after['approval']['chain']);
        self::assertSame(ClosingApproval::REVIEW, $after['approval']['chain'][0]['operation']);
        self::assertSame(Approval::APPROVED, $after['approval']['chain'][0]['status']);
        self::assertFalse($after['approval']['chain'][0]['binds_current_state']);
    }

    /**
     * R12.13: reopening invalidates, keeps and marks — it never deletes. Two approvers agree to it, and
     * until the second has, the period is signed.
     */
    #[Test]
    public function reopening_keeps_the_approval_and_marks_it_as_no_longer_binding(): void
    {
        [$period, $workspace] = $this->reviewedPeriod();

        [$approval] = $workspace->requestStage($period, ClosingApproval::APPROVE, $this->approver());
        self::assertInstanceOf(Approval::class, $approval);
        $this->decide($approval, $this->secondApprover());

        $approved = $this->signedOff($period);

        $digestWhenApproved = (string) $approval->fresh()?->payload_digest;

        [$asked, $problems] = app(ClosingReopening::class)->ask($approved, $this->approver(), 'A supplier invoice arrived late.');

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $asked);
        $this->decide($asked, $this->approver());
        self::assertSame(ClosingLifecycle::APPROVED, $period->fresh()?->status);

        $this->decide($this->waitingBeside($asked), $this->secondApprover());

        $reopened = $period->fresh();
        self::assertInstanceOf(ClosingPeriod::class, $reopened);
        self::assertSame(ClosingLifecycle::REOPENED, $reopened->status);

        // The row survives, with its original digest and its original decision.
        $stored = $approval->fresh();
        self::assertInstanceOf(Approval::class, $stored);
        self::assertSame(Approval::APPROVED, $stored->status);
        self::assertSame($digestWhenApproved, (string) $stored->payload_digest);

        $readiness = (new ClosingReadiness($this->ledgerThat(clean: true, checksRun: 7)))->for($reopened);

        self::assertSame(ClosingReadiness::APPROVAL_INVALIDATED, $readiness['state']);
        self::assertTrue($readiness['approval']['invalidated']);
        self::assertNull($readiness['approval']['standing']);
    }

    #[Test]
    public function reopening_needs_a_reason_and_two_who_may_approve(): void
    {
        [$period, $workspace] = $this->reviewedPeriod();

        [$approval] = $workspace->requestStage($period, ClosingApproval::APPROVE, $this->approver());
        self::assertInstanceOf(Approval::class, $approval);
        $this->decide($approval, $this->secondApprover());
        $approved = $this->signedOff($period);

        $reopening = app(ClosingReopening::class);

        [, $noReason] = $reopening->ask($approved, $this->approver(), '  ');
        self::assertSame(['missing:reason'], $noReason);

        // Reviewing it is no part of opening it again.
        [, $noGrant] = $reopening->ask($approved, $this->reviewer(), 'Because.');
        self::assertSame(['not_permitted'], $noGrant);

        // Whoever prepared it may ask, and has no say in the answer.
        [$asked, $problems] = $reopening->ask($approved, $this->closer(), 'Because.');
        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $asked);

        [$decided, $refused] = app(ApprovalGate::class)->approve(
            (int) $asked->id, $this->closer(), (string) $asked->payload_digest, null, 'Chartered accountant',
        );
        self::assertNull($decided);
        self::assertSame(['not_permitted', 'you_prepared_it'], $refused);
        self::assertSame(ClosingLifecycle::APPROVED, $period->fresh()?->status);
    }

    /** An approved close is read-only until somebody reopens it, which is an act with a reason. */
    #[Test]
    public function an_approved_period_takes_no_further_work(): void
    {
        [$period, $workspace] = $this->reviewedPeriod();

        [$approval] = $workspace->requestStage($period, ClosingApproval::APPROVE, $this->approver());
        self::assertInstanceOf(Approval::class, $approval);
        $this->decide($approval, $this->secondApprover());
        $approved = $this->signedOff($period);

        [$row, $problems] = $workspace->raise($approved, $this->blockerAttributes(), $this->closer());

        self::assertNull($row);
        self::assertSame(['period_is_approved'], $problems);
    }

    // ── The vocabulary ────────────────────────────────────────────────────────────────

    /** R12.17: no state in the closing vocabulary is named compliant, audited or filed. */
    #[Test]
    public function no_closing_state_is_named_compliant_audited_or_filed(): void
    {
        $words = ['compliant', 'audited', 'filed', 'submitted', 'accepted'];

        foreach ([...ClosingLifecycle::ALL, ...ClosingReadiness::STATES] as $state) {
            foreach ($words as $word) {
                self::assertStringNotContainsString($word, $state, $state.' reads as '.$word);
            }
        }
    }

    /** R12.16 and V3 §30: readiness is never a score. */
    #[Test]
    public function readiness_publishes_no_score_and_says_why(): void
    {
        $period = $this->openMonth();

        $readiness = (new ClosingReadiness(new NoLedgerReview))->for($period);

        self::assertNull($readiness['how_this_was_measured']['score']);
        self::assertNotSame('', trim((string) $readiness['how_this_was_measured']['why_no_score']));
        self::assertNotSame('', trim((string) $readiness['how_this_was_measured']['why_no_score_ar']));

        // The denominator beside it, so a verdict over six items cannot read as a verdict over ten.
        self::assertSame(6, $readiness['how_this_was_measured']['blocking_checklist_items']);
        self::assertSame(0, $readiness['how_this_was_measured']['blocking_checklist_items_complete']);
    }

    /** R12.17: the sentence travels in the payload, in both languages. */
    #[Test]
    public function every_readiness_payload_carries_the_disclaimer_in_both_languages(): void
    {
        $readiness = (new ClosingReadiness(new NoLedgerReview))->for($this->openMonth());

        foreach (['en', 'ar'] as $language) {
            self::assertNotSame('', trim((string) $readiness['disclaimer'][$language]));
        }

        self::assertStringContainsString('not an audited financial statement', $readiness['disclaimer']['en']);
        self::assertStringContainsString('not a legally compliant filing', $readiness['disclaimer']['en']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /**
     * The workspace the application hands out, reading the ledger this test describes.
     *
     * The review is bound and not passed in, because a decision on the shared approval gate reads
     * the period again for itself and has to find the same ledger.
     */
    private function workspace(?LedgerReview $ledger = null): ClosingWorkspace
    {
        $this->app->instance(LedgerReview::class, $ledger ?? new NoLedgerReview);

        return app(ClosingWorkspace::class);
    }

    /**
     * A stub of the shape `BooksAudit::run()` returns, so the test exercises the real contract.
     *
     * @param  list<array<string, mixed>>  $findings
     * @param  list<array<string, mixed>>  $notChecked
     */
    private function ledgerThat(bool $clean, int $checksRun, array $findings = [], array $notChecked = []): LedgerReview
    {
        return new class($clean, $checksRun, $findings, $notChecked) implements LedgerReview
        {
            /**
             * @param  list<array<string, mixed>>  $findings
             * @param  list<array<string, mixed>>  $notChecked
             */
            public function __construct(
                private readonly bool $clean,
                private readonly int $checksRun,
                private readonly array $findings,
                private readonly array $notChecked,
            ) {}

            public function for(ClosingPeriod $period): array
            {
                return [
                    'clean' => $this->clean,
                    'checks_run' => $this->checksRun,
                    'findings' => $this->findings,
                    'not_checked' => $this->notChecked,
                    'withheld' => [],
                    'reason' => null,
                    'reason_ar' => null,
                ];
            }

            public function figures(ClosingPeriod $period): ?array
            {
                return null;
            }
        };
    }

    private function openMonth(): ClosingPeriod
    {
        [$period, $problems] = $this->workspace()->open(
            $this->company,
            ClosingScope::MONTH,
            CarbonImmutable::parse('2026-11-15'),
            $this->closer(),
        );

        self::assertInstanceOf(ClosingPeriod::class, $period, implode(',', $problems));

        return $period;
    }

    private function openQuarter(): ClosingPeriod
    {
        [$period, $problems] = $this->workspace()->open(
            $this->company,
            ClosingScope::QUARTER,
            CarbonImmutable::parse('2026-11-15'),
            $this->closer(),
        );

        self::assertInstanceOf(ClosingPeriod::class, $period, implode(',', $problems));

        return $period;
    }

    /** A month whose checklist is complete, so only the ledger decides. */
    private function readyPeriod(): ClosingPeriod
    {
        $period = $this->openMonth();
        $this->completeEveryItem($period);

        return $period->fresh() ?? $period;
    }

    /**
     * A ready month with a standing accountant review and a status of `in_review`.
     *
     * @return array{0: ClosingPeriod, 1: ClosingWorkspace}
     */
    private function reviewedPeriod(): array
    {
        $period = $this->readyPeriod();
        $workspace = $this->workspace($this->ledgerThat(clean: true, checksRun: 7));

        [$review, $problems] = $workspace->requestStage($period, ClosingApproval::REVIEW, $this->closer());
        self::assertInstanceOf(Approval::class, $review, implode(',', $problems));

        $this->decide($review, $this->reviewer());
        $this->resolveScopesFor($this->closer());

        // Asking for the review is what put the period in review. Nobody has to move it by hand.
        $reviewed = $period->fresh() ?? $period;
        self::assertSame(ClosingLifecycle::IN_REVIEW, $reviewed->status);

        return [$reviewed, $workspace];
    }

    /** The period as the final approval left it, read by somebody who may work on it. */
    private function signedOff(ClosingPeriod $period): ClosingPeriod
    {
        $this->resolveScopesFor($this->approver());

        $approved = $period->fresh();
        self::assertInstanceOf(ClosingPeriod::class, $approved);
        self::assertSame(ClosingLifecycle::APPROVED, $approved->status);

        return $approved;
    }

    private function decide(Approval $approval, User $by): void
    {
        $this->resolveScopesFor($by);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $by,
            (string) $approval->payload_digest,
            null,
            'Chartered accountant, stated by the decider and not verified here.',
        );

        self::assertInstanceOf(Approval::class, $decided, implode(',', $problems));
    }

    /** The second signature, asked for by the first. */
    private function waitingBeside(Approval $first): Approval
    {
        $second = ClosingApproval::secondOf($first);
        self::assertInstanceOf(Approval::class, $second);
        self::assertTrue($second->isPending());

        return $second;
    }

    private function completeEveryItem(ClosingPeriod $period): void
    {
        foreach (array_keys(ChecklistRegistry::forScope((string) $period->scope)) as $key) {
            [$row, $problems] = $this->workspace()->complete($period, $key, $this->closer(), 'fixture evidence');

            self::assertNotNull($row, $key.': '.implode(',', $problems));
        }
    }

    /** @return array<string, mixed> */
    private function blockerAttributes(): array
    {
        return [
            'subject' => 'A supplier confirmation',
            'subject_ar' => 'تأكيد من مورّد',
            'affects' => 'One payable balance',
            'affects_ar' => 'رصيد دائن واحد',
        ];
    }

    private ?User $closerUser = null;

    private ?User $reviewerUser = null;

    private ?User $approverUser = null;

    private ?User $secondApproverUser = null;

    /** Prepares the period: every figure permission the checklist asks for, and the work on a close. */
    private function closer(): User
    {
        $this->closerUser ??= $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_PREPARE_CLOSING,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::LEGAL_MANAGE_ENTITIES,
        ], [(int) $this->company->id]);

        $this->resolveScopesFor($this->closerUser);

        return $this->closerUser;
    }

    private function reviewer(): User
    {
        $this->reviewerUser ??= $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_REVIEW_CLOSING],
            [(int) $this->company->id],
        );

        return $this->reviewerUser;
    }

    private function approver(): User
    {
        $this->approverUser ??= $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_PREPARE_CLOSING,
            Permissions::LEGAL_APPROVE_CLOSING,
        ], [(int) $this->company->id]);

        $this->resolveScopesFor($this->approverUser);

        return $this->approverUser;
    }

    private function secondApprover(): User
    {
        $this->secondApproverUser ??= $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING],
            [(int) $this->company->id],
        );

        return $this->secondApproverUser;
    }

    private function resolveScopesFor(User $user): void
    {
        $this->actingAs($user);

        app(CompanyContext::class)->resolve($user);
        app(LegalEntityContext::class)->resolve($user);
    }

    private function linkedEntity(): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Closing Workspace Fixture WLL',
            'country_code' => 'KW',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    private function recordFiscalPeriod(LegalEntity $entity, int $month, int $day): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::FISCAL_PERIOD,
            'value' => ['start_month' => $month, 'start_day' => $day],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2020-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->userWith([], [], true)->id,
        ]);
    }
}
