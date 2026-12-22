<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Closing\LedgerReview;
use App\Models\AccountingEntryLine;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use App\Providers\Legal\BooksLedgerReview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * A close, checked by the audit engine itself over a small set of books.
 *
 * `ClosingWorkspaceTest` proves the rules with a stand-in review. This file proves the join: that
 * the books are really read, that what they say reaches the close in the right words, and that a
 * signature stands for the figures it was given on and for nobody's reading of them in particular.
 */
final class ClosingLedgerReviewTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');

        // November: capital in, one sale with tax and its receipt, one bill, one credit note.
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');
        $this->document($this->company, '2026-11-20', '100.000', '5.000', 'out_refund');
    }

    // ── What the checks say, in the close's own words ─────────────────────────────────

    #[Test]
    public function books_that_agree_with_themselves_hold_nothing(): void
    {
        $readiness = $this->readiness($this->openNovember());

        self::assertSame([], $this->ledgerHolds($readiness));
        self::assertTrue($readiness['reconciliation']['clean']);
        self::assertGreaterThan(0, $readiness['reconciliation']['checks_run']);
        self::assertNotNull($readiness['reconciliation']['read_at']);

        // Clean checks are listed as clean, with what they looked at, and hold nothing.
        $entries = collect($readiness['reconciliation']['findings'])->firstWhere('key', 'entries_balance');
        self::assertSame(LedgerReview::CLEAN, $entries['status']);
        self::assertSame(4, $entries['examined']);
        self::assertNotSame('', $entries['label_ar']);
    }

    #[Test]
    public function an_entry_that_does_not_balance_holds_the_close_and_is_named(): void
    {
        $this->journalEntry($this->company, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank', 'BNK1/2026/11/7');

        $readiness = $this->readiness($this->openNovember());

        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);
        self::assertSame([['reconciliation_finding', 'entries_balance']], $this->ledgerHolds($readiness));

        $finding = collect($readiness['reconciliation']['findings'])->firstWhere('key', 'entries_balance');
        self::assertSame('BNK1/2026/11/7', $finding['evidence'][0]['reference']);
    }

    /** A check that could not run is not a check that found nothing. */
    #[Test]
    public function a_check_that_could_not_run_holds_the_close(): void
    {
        SyncCheckpoint::query()->where('step_key', 'reconciliations')->delete();

        $readiness = $this->readiness($this->openNovember());

        self::assertSame([['reconciliation_not_checked', 'reconciliation_consistency']], $this->ledgerHolds($readiness));
        self::assertFalse($readiness['reconciliation']['clean']);
    }

    /** Tax was charged and nobody has said whether the business may charge it. */
    #[Test]
    public function a_close_waits_until_somebody_says_whether_the_company_is_registered(): void
    {
        $settings = CompanyTaxSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->id);
        $settings->update(['registration_state' => CompanyTaxSetting::UNKNOWN]);
        $period = $this->openNovember();

        $readiness = $this->readiness($period);
        self::assertSame([['reconciliation_not_checked', 'tax_settings_agreement']], $this->ledgerHolds($readiness));
        self::assertSame(ClosingReadiness::BLOCKED, $readiness['state']);

        $settings->update(['registration_state' => CompanyTaxSetting::REGISTERED]);
        self::assertSame([], $this->ledgerHolds($this->readiness($period)));
    }

    #[Test]
    public function books_nobody_has_read_are_said_once(): void
    {
        SyncCheckpoint::query()->delete();

        $readiness = $this->readiness($this->openNovember($this->other));

        self::assertSame([['books_never_read', 'ledger']], $this->ledgerHolds($readiness));
        self::assertFalse($readiness['reconciliation']['clean']);
    }

    /** A holding company may do nothing for a month, and the month is still closed. */
    #[Test]
    public function a_month_in_which_a_company_did_nothing_can_be_closed(): void
    {
        $readiness = $this->readiness($this->openNovember($this->other));

        self::assertSame(0, $readiness['reconciliation']['checks_run']);
        self::assertSame([], $this->ledgerHolds($readiness));
        self::assertContains(true, array_column($readiness['reconciliation']['not_checked'], 'nothing_to_check'));
    }

    /**
     * A company's books are closed in their own currency.
     *
     * The second company keeps its books in dirhams and its owner reads in dinars. Whether one can
     * be turned into the other is a question about the owner's combined view, not about its books.
     */
    #[Test]
    public function a_readers_currency_does_not_hold_a_companys_close(): void
    {
        $this->owner()->forceFill(['reporting_currency' => 'KWD'])->save();

        self::assertSame([], $this->ledgerHolds($this->readiness($this->openNovember($this->other))));

        $audit = app(BooksAudit::class)->runForTheBooks(new AuditScope([(int) $this->other->id], $this->november()));
        self::assertSame(['exchange_rates_present'], array_values(array_map(
            static fn (array $row): string => $row['check'],
            array_filter($audit['findings'], static fn (array $row): bool => $row['status'] === 'found'),
        )));
    }

    #[Test]
    public function a_period_older_than_what_was_imported_is_held(): void
    {
        $this->booksRead($this->company, '2026-12-09 22:00:00', heldFrom: '2026-11-10');

        self::assertSame(
            [['books_before_coverage', 'ledger']],
            $this->ledgerHolds($this->readiness($this->openNovember())),
        );
    }

    /** Read during the evening of the last day: whatever was posted after that is not here. */
    #[Test]
    public function books_last_read_before_the_period_ended_are_held(): void
    {
        $this->booksRead($this->company, CarbonImmutable::parse('2026-11-30 21:00:00', 'Asia/Kuwait'));

        self::assertSame(
            [['books_not_read_since', 'ledger']],
            $this->ledgerHolds($this->readiness($this->openNovember())),
        );

        $this->booksRead($this->company, CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Kuwait'));

        self::assertSame([], $this->ledgerHolds($this->readiness($this->openNovember())));
    }

    #[Test]
    public function a_period_that_has_not_ended_cannot_be_signed(): void
    {
        [$december] = $this->workspace()->open($this->company, ClosingScope::MONTH, CarbonImmutable::parse('2026-12-05'), $this->owner());
        self::assertInstanceOf(ClosingPeriod::class, $december);

        self::assertContains('period_not_over', array_column($this->readiness($december)['holding_the_close'], 'reason'));

        // The first moment after it is over in Kuwait, which is not the first moment in UTC.
        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:01', 'Asia/Kuwait'));
        self::assertNotContains('period_not_over', array_column($this->readiness($december)['holding_the_close'], 'reason'));
    }

    // ── One answer for everybody ──────────────────────────────────────────────────────

    /**
     * An approval binds to a state of the books, so the state cannot depend on who is looking.
     *
     * What does depend on it is what they are shown: the amounts and the record names belong to
     * people who may see the company's figures.
     */
    #[Test]
    public function the_state_and_its_digest_do_not_depend_on_the_reader(): void
    {
        $this->journalEntry($this->company, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank', 'BNK1/2026/11/7');
        $period = $this->openNovember();

        $full = $this->readFor($period, [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]);
        $partial = $this->readFor($period, [Permissions::LEGAL_VIEW]);

        self::assertSame($full['source_fingerprint'], $partial['source_fingerprint']);
        self::assertSame($full['state'], $partial['state']);

        // Held, and told that it is held, without what was found.
        $holds = array_column($partial['holding_the_close'], 'reason');
        self::assertContains('reconciliation_withheld', $holds);
        self::assertNotContains('reconciliation_finding', $holds);

        $seen = (string) json_encode($partial, JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString('BNK1/2026/11/7', $seen);
        self::assertStringNotContainsString('1000.000', $seen);
        self::assertNull($partial['reconciliation']['clean']);
        self::assertNotSame([], $partial['reconciliation']['withheld']);

        // And nobody is handed the totals behind the digest.
        self::assertArrayNotHasKey('figures', $full['reconciliation']);
        self::assertStringContainsString('BNK1/2026/11/7', (string) json_encode($full, JSON_UNESCAPED_SLASHES));
    }

    /** The two ends of one signature: asked for by one person, given by another who sees less. */
    #[Test]
    public function an_approval_stands_whoever_asked_and_whoever_signed(): void
    {
        $period = $this->openNovember();
        $this->completeEverything($period);

        $this->sign($period);

        $readiness = $this->readFor($period->fresh(), [Permissions::LEGAL_VIEW]);

        self::assertSame(ClosingReadiness::APPROVAL_RECORDED, $readiness['state']);
        self::assertSame([], $readiness['holding_the_close']);
        self::assertSame(ClosingLifecycle::APPROVED, $period->fresh()?->status);
    }

    // ── A signature stands for the figures ────────────────────────────────────────────

    /**
     * Every check is as clean after this invoice as before it. The month is not the same month.
     */
    #[Test]
    public function an_invoice_posted_into_a_signed_month_ends_the_signature(): void
    {
        $period = $this->openNovember();
        $this->completeEverything($period);
        $this->sign($period);
        $before = $this->readiness($period);

        $this->document($this->company, '2026-11-28', '10.000', '0.500');

        $after = $this->readiness($period);

        self::assertSame($before['reconciliation']['clean'], $after['reconciliation']['clean']);
        self::assertSame($before['reconciliation']['checks_run'], $after['reconciliation']['checks_run']);
        self::assertSame(ClosingReadiness::APPROVAL_INVALIDATED, $after['state']);

        // Kept and marked, not deleted.
        self::assertTrue($after['approval']['invalidated']);
        self::assertContains(Approval::APPROVED, array_column($after['approval']['chain'], 'status'));
    }

    /** An amount moved between two accounts leaves every total of the month where it was. */
    #[Test]
    public function an_entry_moved_to_another_account_ends_the_signature_too(): void
    {
        $period = $this->openNovember();
        $this->completeEverything($period);
        $this->sign($period);

        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('account_code', '6000')
            ->update(['account_odoo_id' => $this->accountOdooId($this->company, '6900'), 'account_code' => '6900']);

        self::assertSame(ClosingReadiness::APPROVAL_INVALIDATED, $this->readiness($period)['state']);
    }

    /** What happens to other months, to drafts, or to other companies does not reach back into it. */
    #[Test]
    public function what_does_not_belong_to_the_month_leaves_the_signature_standing(): void
    {
        $this->openBook($this->other);
        $period = $this->openNovember();
        $this->completeEverything($period);
        $this->sign($period);

        $this->document($this->company, '2026-12-03', '700.000', '35.000');
        $this->document($this->company, '2026-11-29', '60.000', '3.000', state: 'draft');
        $this->document($this->other, '2026-11-15', '5000.000');

        // The customer pays the November invoice in December.
        Invoice::query()->withoutGlobalScopes()->where('company_id', $this->company->id)
            ->where('move_type', 'out_invoice')->whereDate('invoice_date', '2026-11-05')
            ->update(['payment_state' => 'paid', 'amount_residual' => '0', 'amount_residual_signed' => '0']);

        self::assertSame(ClosingReadiness::APPROVAL_RECORDED, $this->readiness($period)['state']);
    }

    /**
     * News about signed figures is news, and is not covered by the signature.
     *
     * The line is marked settled with nothing recorded that settles it, which changes no figure of
     * November and is still something the owner should see.
     */
    #[Test]
    public function a_finding_on_unmoved_figures_is_noticed_beside_the_signature(): void
    {
        $period = $this->openNovember();
        $this->completeEverything($period);
        $this->sign($period);

        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('company_id', $this->company->id)->where('account_type', 'asset_receivable')
            ->where('debit', '>', 0)
            ->update(['reconciled' => true, 'amount_residual' => '1050.000']);

        $readiness = $this->readiness($period);

        self::assertSame(ClosingReadiness::APPROVAL_RECORDED, $readiness['state']);
        self::assertSame([], $readiness['holding_the_close']);
        self::assertSame(['reconciliation_consistency'], array_column($readiness['noticed_since_approval'], 'subject'));
    }

    // ── Scope ─────────────────────────────────────────────────────────────────────────

    #[Test]
    public function reading_the_books_gives_the_request_its_companies_back(): void
    {
        $context = app(CompanyContext::class);
        $reader = $this->userWith([Permissions::FINANCE_VIEW], [(int) $this->company->id, (int) $this->other->id]);
        $context->resolve($reader, [(int) $this->other->id]);
        $scope = new AuditScope([(int) $this->company->id], $this->november());

        app(BooksAudit::class)->run($scope, $reader);
        self::assertSame([(int) $this->other->id], $context->ids());

        app(BooksAudit::class)->runForTheBooks($scope);
        self::assertSame([(int) $this->other->id], $context->ids());

        try {
            $context->runOver([(int) $this->company->id], static fn () => throw new RuntimeException('a check failed'));
        } catch (RuntimeException) {
            // What is being tested is what is left behind.
        }

        self::assertSame([(int) $this->other->id], $context->ids());
        self::assertFalse($context->isGranted((int) Company::query()->max('id') + 1));
    }

    /** Two Odoo databases number their records from one, so the same ids mean different things. */
    #[Test]
    public function another_connections_books_never_reach_this_close(): void
    {
        $elsewhere = OdooConnection::query()->create([
            'name' => 'Second account', 'base_url' => 'https://second-account.odoo.com', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0, 'health_state' => 'unknown',
        ]);
        $twin = Company::query()->create([
            'odoo_connection_id' => $elsewhere->id, 'odoo_id' => $this->company->odoo_id,
            'name' => 'Twin company', 'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 9,
        ]);
        $this->openBook($twin);

        $period = $this->openNovember();
        $before = $this->readiness($period);

        // The same account ids, the same month, a balance that does not add up.
        $this->journalEntry($twin, '2026-11-25', [['1010', '40', '0'], ['4900', '0', '30']], 'bank', 'TWIN/1');

        $after = $this->readiness($period);

        self::assertSame($before['source_fingerprint'], $after['source_fingerprint']);
        self::assertSame([], $this->ledgerHolds($after));
        self::assertStringNotContainsString('TWIN/1', (string) json_encode($after));

        // Never read, for all that the other connection was read this morning.
        self::assertSame(
            ['books_not_read_since'],
            array_values(array_unique(array_filter(
                array_column($this->readiness($this->openNovember($twin))['holding_the_close'], 'reason'),
                static fn (string $reason): bool => str_starts_with($reason, 'books_'),
            ))),
        );
    }

    /**
     * The workspace the routes are handed reads the books.
     *
     * Asked of the container because that is where it went wrong: a class-typed argument with a
     * default is given the default, silently, unless the class is bound.
     */
    #[Test]
    public function the_container_hands_out_a_workspace_that_reads_the_books(): void
    {
        self::assertInstanceOf(BooksLedgerReview::class, app(LedgerReview::class));

        $period = $this->openNovember();
        $this->completeEverything($period);

        [$approval, $problems] = app(ClosingWorkspace::class)->requestStage($period, ApprovalOperation::CLOSING_REVIEW, $this->owner());

        self::assertSame([], $problems);
        self::assertSame('ready_for_review', $approval?->payload['readiness_state']);
        self::assertGreaterThan(0, $approval->payload['reconciliation_checks_run']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private ?User $owner = null;

    private function owner(): User
    {
        $this->owner ??= $this->userWith([], [], true);
        app(CompanyContext::class)->resolve($this->owner);

        return $this->owner;
    }

    private function workspace(): ClosingWorkspace
    {
        $this->owner();

        return app(ClosingWorkspace::class);
    }

    private function openNovember(?Company $company = null): ClosingPeriod
    {
        [$period, $problems] = $this->workspace()->open(
            $company ?? $this->company,
            ClosingScope::MONTH,
            CarbonImmutable::parse('2026-11-15'),
            $this->owner(),
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(ClosingPeriod::class, $period);

        return $period;
    }

    private function completeEverything(ClosingPeriod $period): void
    {
        foreach (array_keys(ChecklistRegistry::forScope((string) $period->scope)) as $key) {
            [, $problems] = $this->workspace()->complete($period, (string) $key, $this->owner());
            self::assertSame([], $problems);
        }
    }

    /** Both stages, each asked for by the owner and decided by somebody else. */
    private function sign(ClosingPeriod $period): void
    {
        $workspace = $this->workspace();

        foreach ([ApprovalOperation::CLOSING_REVIEW, ApprovalOperation::CLOSING_APPROVE] as $stage) {
            $period = $period->fresh() ?? $period;
            [$approval, $problems] = $workspace->requestStage($period, $stage, $this->owner());
            self::assertSame([], $problems, $stage);

            $second = $this->userWith([], [], true);
            app(CompanyContext::class)->resolve($second);
            [$decided, $problems] = app(ApprovalGate::class)->approve(
                (int) $approval?->id, $second, (string) $approval?->payload_digest, null, 'Accountant',
            );
            self::assertSame([], $problems, $stage);
            self::assertTrue((bool) $decided?->isApproved());

            // Deciding is what moves the period. Nobody has to say so a second time.
            $to = $stage === ApprovalOperation::CLOSING_REVIEW ? ClosingLifecycle::IN_REVIEW : ClosingLifecycle::APPROVED;
            self::assertSame($to, $period->fresh()?->status, $stage);
        }

        $this->owner();
    }

    /** @return array<string, mixed> */
    private function readiness(ClosingPeriod $period): array
    {
        $this->owner();

        return app(ClosingReadiness::class)->for($period->fresh() ?? $period);
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    private function readFor(?ClosingPeriod $period, array $permissions): array
    {
        self::assertInstanceOf(ClosingPeriod::class, $period);
        $reader = $this->userWith($permissions, [(int) $this->company->id]);
        app(CompanyContext::class)->resolve($reader);

        return app(ClosingReadiness::class)->readFor($period, $reader);
    }

    /**
     * What the books are holding back, without the checklist nobody has worked through yet.
     *
     * @param  array<string, mixed>  $readiness
     * @return list<array{0: string, 1: string}>
     */
    private function ledgerHolds(array $readiness): array
    {
        $holds = [];

        foreach ($readiness['holding_the_close'] as $hold) {
            if (! in_array($hold['reason'], ['checklist_item_outstanding', 'missing_data_unanswered', 'period_not_over'], true)) {
                $holds[] = [$hold['reason'], $hold['subject']];
            }
        }

        return $holds;
    }

    private function november(): DateRange
    {
        return DateRange::of('2026-11-01', '2026-11-30');
    }
}
