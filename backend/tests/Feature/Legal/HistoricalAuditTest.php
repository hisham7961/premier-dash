<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Audit\HistoricalAudit;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\Support\RuleCase;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * The continuous financial audit, walked through history — V4 §11's R11.20, R11.21, R11.22, R11.25
 * and R11.26.
 *
 * ## The test this file exists for
 *
 * {@see self::a_period_before_a_rate_change_is_judged_on_the_old_rate_and_a_period_after_it_on_the_new}
 * is the whole point. Everything else here is a guard around it.
 *
 * The failure it exists to catch is not a crash. It is a *plausible number*: a 2024 quarter audited
 * against the rate that took effect in 2025, printed with every rule version cited correctly
 * underneath it, differing from the owner's filed return by exactly the rate change. Nobody catches
 * that from the figure — a quarter 5% out is a quarter somebody reconciles for an afternoon and then
 * starts doubting their accountant over.
 *
 * It is worth stating exactly how the naive implementation fails, because it fails *silently in the
 * other direction too*. `LegalRuleRegistry::activate()` marks the predecessor `superseded` the moment
 * its successor goes live, so an audit that asked for what is `active` does not report 2024 at the
 * wrong rate; it reports 2024 as having **no rule in force at all**, and a run over the owner's first
 * three years comes back entirely "not checked" with nothing to say why. Both halves are asserted
 * below: the old version is found, *and* it is found as the old version.
 *
 * ## Why the fixture is so much ceremony
 *
 * Because the database will not accept a shortcut. An active rule version must name an approval, cite
 * an accepted source text, and be decided by a second person; the dates of an active row are frozen,
 * so a version's `effective_to` has to be set before it is activated or not at all; and a successor
 * cannot activate unless it names the version it supersedes. Six objects and two people per rule,
 * twice. That is V4 §29 doing its job, and a fixture that could fabricate a rate would be testing a
 * state the product cannot reach.
 */
final class HistoricalAuditTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase, SupersedesAnApprovedRule;

    private int $companyId;

    private int $connectionId;

    private Jurisdiction $jurisdiction;

    private ?User $reader = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->connectionId = (int) $connection->id;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ── The one that matters ──────────────────────────────────────────────────────────

    /**
     * A rate of 5% in force for 2024, replaced by 10% from 2025. Identical sales of 1,000 in each
     * year, each taxed at 5% in the books.
     *
     * 2024 must be judged clean — the books charged what the law then said. 2025 must be judged as a
     * difference of exactly 50 — the law changed and the books did not. If the audit resolved either
     * period at today's date, or at the run's end date, or once for the whole window, one of those
     * two assertions fails.
     */
    #[Test]
    public function a_period_before_a_rate_change_is_judged_on_the_old_rate_and_a_period_after_it_on_the_new(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        [$old, $new] = $this->twoDatedRates();

        // Identical sales, identical tax, one in each year. The books charged 5% throughout.
        $this->sale(base: '1000.000', tax: '50.000', date: '2024-06-15');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-06-15');

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2024-01-01', '2025-12-31');

        $y2024 = $this->period($run, '2024');
        $y2025 = $this->period($run, '2025');

        // Both periods were examined, each against the version that governed it — and the version
        // ids are the heart of R11.21: a conclusion about 2024 that names the 2025 version is
        // reproducible against the wrong law.
        self::assertSame(LegalAuditPeriod::EXAMINED, $y2024->state);
        self::assertSame(LegalAuditPeriod::EXAMINED, $y2025->state);
        self::assertSame([(int) $old->id], $y2024->ruleVersionIds(), '2024 must be judged on the 2024 version');
        self::assertSame([(int) $new->id], $y2025->ruleVersionIds(), '2025 must be judged on the 2025 version');

        // And the walk was made at each period's own first day, not at today's date and not at the
        // run's end. A sweep that resolved once would show the same date on both rows.
        self::assertSame('2024-01-01', $y2024->rules_resolved_on?->toDateString());
        self::assertSame('2025-01-01', $y2025->rules_resolved_on?->toDateString());

        // 2024: the books charged 5% and the law said 5%. Nothing to report.
        self::assertSame(0, (int) $y2024->findings_count, '2024 charged the rate in force in 2024');

        // 2025: the books still charged 5% and the law now said 10%. A difference of 50 on 1,000.
        $finding = LegalAuditFinding::query()
            ->where('legal_audit_period_id', $y2025->id)
            ->where('finding_type', FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE)
            ->first();

        self::assertInstanceOf(LegalAuditFinding::class, $finding, '2025 must be reported against the 2025 rate');
        self::assertSame('50.000', $finding->figures['tax_recorded']);
        self::assertSame('100.000', $finding->figures['tax_estimated']);
        self::assertSame('50.000', $finding->figures['difference']);
        self::assertSame('KWD', $finding->currency_code);
        self::assertSame([(int) $new->id], array_map(intval(...), $finding->rule_version_ids));
        self::assertSame(FindingConfidence::RULE_APPLIED, $finding->confidence);
    }

    /**
     * A company in an emirate answers to the law of its country, which is where the rate is approved.
     * Read by the emirate alone, its whole history would come back as having no rule to judge it by.
     */
    #[Test]
    public function a_company_in_a_part_of_a_country_is_judged_by_the_law_the_country_had_then(): void
    {
        $part = Jurisdiction::query()->create([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $this->jurisdiction->id,
            'name' => 'Fixture part', 'name_ar' => 'جزء اختباري', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $entity = $this->entity();
        $entity->forceFill(['jurisdiction_id' => $part->id])->save();
        $this->link($entity, 'verified');
        [$old, $new] = $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '50.000', date: '2024-06-15');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-06-15');

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2024-01-01', '2025-12-31');

        self::assertSame([[(int) $old->id], 0], [$this->period($run, '2024')->ruleVersionIds(), (int) $this->period($run, '2024')->findings_count]);
        self::assertSame([(int) $new->id], $this->period($run, '2025')->ruleVersionIds());
        self::assertSame('50.000', $this->onlyFindingOf($run, '2025')->figures['difference']);
    }

    /**
     * The same fixture read the other way: the 2024 version is superseded, and it still answers for
     * 2024.
     *
     * This asserts the mechanism rather than the outcome, because it is the mechanism a later
     * refactor would break. Somebody narrowing the walk to `active` versions would see the test above
     * fail as "no rule in force", and might conclude the fixture was wrong rather than the change.
     */
    #[Test]
    public function a_superseded_version_answers_for_the_dates_it_governed_and_for_no_others(): void
    {
        $this->entity();
        [$old, $new] = $this->twoDatedRates();

        self::assertSame(LegalRuleVersion::SUPERSEDED, $old->fresh()?->status);
        self::assertSame(LegalRuleVersion::ACTIVE, $new->fresh()?->status);

        $rules = new RulesInForce;
        $jurisdiction = (int) $this->jurisdiction->id;

        $walk = $rules->governingOn($jurisdiction, '2024-06-15', [RuleOutcome::RATE]);
        self::assertCount(1, $walk['governing']);
        self::assertSame((int) $old->id, (int) $walk['governing'][0][1]->id);
        self::assertSame([], $walk['ambiguous']);

        // And asked about a 2025 date it answers the successor, so reading superseded versions has
        // not simply made every version answer every date.
        $later = $rules->governingOn($jurisdiction, '2025-06-15', [RuleOutcome::RATE]);
        self::assertCount(1, $later['governing']);
        self::assertSame((int) $new->id, (int) $later['governing'][0][1]->id);
    }

    /**
     * R11.21 word for word: the law in force at each transaction's own date.
     *
     * 5% to the end of February, 10% from the first of March, and the books went on charging 5%.
     * February's sale is right and March's is 50 short. The rate the quarter opened with would find
     * nothing wrong, the one it closed with would ask for 100 on February too, and weighting the two
     * by the days each was in force would give a figure no statute states.
     */
    #[Test]
    public function a_rate_change_inside_a_period_is_judged_sale_by_sale_and_no_blended_rate_is_computed(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        [$old, $new] = $this->twoDatedRates(oldTo: '2025-02-28', newFrom: '2025-03-01');

        // The two days either side of the change, so a date read one day out moves a sale across it.
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-02-28');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-03-01');

        $run = $this->sweep($entity, AuditPeriod::QUARTER, '2025-01-01', '2025-03-31');
        $period = $this->period($run, '2025-Q1');
        $finding = $this->onlyFindingOf($run, '2025-Q1');

        self::assertSame(LegalAuditPeriod::EXAMINED, $period->state);
        self::assertSame(FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE, $finding->finding_type);
        self::assertSame('100.000', $finding->figures['tax_recorded']);
        self::assertSame('150.000', $finding->figures['tax_estimated']);
        self::assertSame('50.000', $finding->figures['difference']);

        // Which version decided which part of the quarter, so the conclusion can be run again.
        self::assertEquals([
            ['rule_key' => 'vat.standard', 'rule_version_id' => (int) $old->id, 'from' => '2025-01-01', 'to' => '2025-02-28'],
            ['rule_key' => 'vat.standard', 'rule_version_id' => (int) $new->id, 'from' => '2025-03-01', 'to' => '2025-03-31'],
        ], $finding->evidence[0]['rules']);
        self::assertSame([(int) $old->id, (int) $new->id], $period->ruleVersionIds());
        self::assertSame([(int) $old->id, (int) $new->id], array_map(intval(...), $finding->rule_version_ids));
    }

    /**
     * R11.21's own acceptance: the same period against the same rule versions gives the same findings
     * byte for byte. The law has moved on by the second run and so has the calendar, and neither may
     * show in what is said of a year that is over.
     */
    #[Test]
    public function the_same_period_run_again_after_the_law_moved_on_gives_the_same_findings_to_the_byte(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        [, $new] = $this->twoDatedRates(oldTo: '2025-02-28', newFrom: '2025-03-01');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-02-28');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-03-01');

        $said = fn (LegalAuditRun $run): array => DB::table('legal_audit_findings')
            ->where('legal_audit_run_id', $run->id)
            ->orderBy('id')
            ->selectRaw('finding_type, scope::text, evidence::text, methodology, methodology_ar, confidence,
                affected_periods::text, remediation, remediation_ar, figures::text, currency_code, rule_version_ids::text')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $first = $this->sweep($entity, AuditPeriod::QUARTER, '2025-01-01', '2025-06-30');

        $this->travel(40)->days();
        $this->supersedeApprovedRule($new, ['rate' => '15', 'unit' => 'percent'], effectiveFrom: '2026-01-01');

        $second = $this->sweep($entity, AuditPeriod::QUARTER, '2025-01-01', '2025-06-30');

        self::assertNotSame((int) $first->id, (int) $second->id);
        self::assertNotSame([], $said($first));
        self::assertSame($said($first), $said($second));
    }

    /** Documents charged tax and their tax lines never arrived: the year is not clean and not short. */
    #[Test]
    public function a_period_missing_tax_lines_is_not_checked_and_says_which_step_to_run(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '50.000', date: '2024-06-15');
        DB::table('invoice_taxes')->delete();

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2024-01-01', '2024-12-31');
        $period = $this->period($run, '2024');

        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $period->state);
        self::assertSame(Unavailable::TAX_LINES_NOT_MIRRORED, $period->unavailable_reason);
        self::assertStringContainsString('missing: 1.', (string) $period->reason);
        self::assertSame(0, (int) $period->findings_count);
    }

    /**
     * Every sale has its tax rate and one is in a currency with no rate of exchange on file. It was
     * reported as a sale no approved rate covers, which sends a reader to the rules for something
     * missing from the currencies. The sales that could be valued agree with the books, and that
     * agreement says nothing of the whole quarter.
     */
    #[Test]
    public function a_period_with_a_sale_of_unknown_value_is_not_checked_and_blames_the_currency(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates(oldTo: '2025-02-28', newFrom: '2025-03-01');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-02-28');
        $this->aSale(connectionId: $this->connectionId, companyId: $this->companyId, moveType: 'out_invoice', base: '400.000', date: '2025-03-01', currency: 'XPF');

        $period = $this->period($this->sweep($entity, AuditPeriod::QUARTER, '2025-01-01', '2025-03-31'), '2025-Q1');

        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $period->state);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $period->unavailable_reason);
        self::assertStringContainsString('covers less of the business', (string) $period->reason);
        self::assertStringContainsString('أقل مما تغطّيه', (string) $period->reason_ar);
        self::assertSame(0, (int) $period->findings_count);
    }

    /** The same quarter where the books followed the law across the change. Nothing to report. */
    #[Test]
    public function books_that_changed_rate_on_the_day_the_law_did_are_clean(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates(oldTo: '2025-02-28', newFrom: '2025-03-01');

        $this->sale(base: '1000.000', tax: '50.000', date: '2025-02-28');
        $this->sale(base: '1000.000', tax: '100.000', date: '2025-03-01');

        $period = $this->period($this->sweep($entity, AuditPeriod::QUARTER, '2025-01-01', '2025-03-31'), '2025-Q1');

        self::assertSame(LegalAuditPeriod::EXAMINED, $period->state);
        self::assertSame(0, (int) $period->findings_count);
    }

    /**
     * Sales from before the first rate this platform holds are uncovered, and the later ones are not
     * compared on their own: what was recorded covers both.
     */
    #[Test]
    public function a_rate_that_starts_inside_a_period_leaves_the_sales_before_it_uncovered(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        [$old] = $this->twoDatedRates(oldFrom: '2024-02-15');

        $this->sale(base: '300.000', tax: '15.000', date: '2024-02-14');
        $this->sale(base: '1000.000', tax: '50.000', date: '2024-02-15');

        $run = $this->sweep($entity, AuditPeriod::QUARTER, '2024-01-01', '2024-03-31');
        $finding = $this->onlyFindingOf($run, '2024-Q1');

        self::assertSame(FindingType::SALES_WITHOUT_A_DECIDED_RATE, $finding->finding_type);
        self::assertSame('300.000', $finding->figures['sales_base_without_a_decided_rate']);
        self::assertSame('1000.000', $finding->figures['sales_base_at_a_decided_rate']);
        self::assertEquals(
            [['rule_key' => 'vat.standard', 'rule_version_id' => (int) $old->id, 'from' => '2024-02-15', 'to' => '2024-03-31']],
            $finding->evidence[0]['rules'],
        );
    }

    /**
     * A change falling exactly on the period boundary is that period's rate, not a change within it.
     *
     * The off-by-one this guards: a period whose rate was introduced on its own first day has one
     * rate, and naming its predecessor beside it would put two versions behind every period after a
     * change, for ever.
     */
    #[Test]
    public function a_change_on_the_periods_first_day_is_not_a_change_within_the_period(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        [, $new] = $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '100.000', date: '2025-06-15');

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2025-01-01', '2025-12-31');
        $period = $this->period($run, '2025');

        self::assertSame(LegalAuditPeriod::EXAMINED, $period->state);
        self::assertSame([(int) $new->id], $period->ruleVersionIds());

        // The books charged 10% and the law said 10%, so the period is clean on the merits too.
        self::assertSame(0, (int) $period->findings_count);
    }

    // ── Unknown is not compliant ──────────────────────────────────────────────────────

    /**
     * A period with no approved rate is reported as not checked, with the reason, and is never
     * counted as clean or estimated at nought.
     */
    #[Test]
    public function a_period_with_no_approved_rate_is_not_checked_rather_than_clean(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->sale(base: '1000.000', tax: '50.000', date: '2024-06-15');

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2024-01-01', '2024-12-31');
        $period = $this->period($run, '2024');

        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $period->state);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $period->unavailable_reason);
        self::assertNotSame('', trim((string) $period->reason));
        self::assertNotSame('', trim((string) $period->reason_ar));
        self::assertSame(0, (int) $run->fresh()?->periods_examined);
        self::assertSame(1, (int) $run->fresh()?->periods_not_checked);
    }

    /**
     * A sweep reaching behind the mirror's earliest document says so, once, naming every period it
     * covers — and those periods are not examined.
     */
    #[Test]
    public function periods_before_the_mirrors_earliest_document_are_disclosed_and_never_examined(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates();

        // The mirror's history starts in 2025. The sweep is asked for 2024 as well.
        $this->sale(base: '1000.000', tax: '100.000', date: '2025-06-15');

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2024-01-01', '2025-12-31');

        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $this->period($run, '2024')->state);
        self::assertSame(Unavailable::BEFORE_COVERAGE, $this->period($run, '2024')->unavailable_reason);
        self::assertSame(LegalAuditPeriod::EXAMINED, $this->period($run, '2025')->state);

        $coverage = LegalAuditFinding::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('finding_type', FindingType::PERIOD_PRECEDES_MIRRORED_HISTORY)
            ->first();

        self::assertInstanceOf(LegalAuditFinding::class, $coverage);
        self::assertSame(['2024'], $coverage->affectedPeriodKeys());
        // A run-level finding names no single period, because its subject is the set.
        self::assertNull($coverage->legal_audit_period_id);
        self::assertSame('2025-06-15', $coverage->evidence[0]['earliest_mirrored_document']);
    }

    /** An entity with no verified company has nothing to audit, and every period says so. */
    #[Test]
    public function a_company_linked_but_not_verified_leaves_every_period_unchecked(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'proposed');
        $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-06-15');

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2025-01-01', '2025-12-31');
        $period = $this->period($run, '2025');

        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $period->state);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $period->unavailable_reason);
        self::assertSame([], $run->companyIds());
    }

    // ── Bounded and resumable ─────────────────────────────────────────────────────────

    /**
     * A run opens with every period written as not attempted, and a bounded pass advances without
     * re-reading the periods already settled.
     *
     * R11.20's acceptance in one test: *"a resumed pass advances the cursor without re-reading
     * finished periods, and an abandoned run leaves unreached periods recorded as not attempted
     * rather than clean"*.
     */
    #[Test]
    public function a_run_enumerates_its_work_up_front_and_a_pass_settles_only_its_budget(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '100.000', date: '2025-06-15');

        $this->resolveScope();
        $audit = new HistoricalAudit;
        [$run] = $audit->open($entity, AuditPeriod::MONTH, '2025-01-01', '2025-12-31', null);

        self::assertInstanceOf(LegalAuditRun::class, $run);
        self::assertSame(12, (int) $run->periods_total);
        self::assertSame(12, $run->periodsNotAttempted());
        self::assertSame(LegalAuditRun::OPEN, $run->state);

        // Nothing is examined by opening, and nothing claims to be.
        self::assertSame(12, LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('state', LegalAuditPeriod::NOT_ATTEMPTED)
            ->count());

        $first = $audit->advance($run, budget: 5);
        self::assertSame(5, $first['periods_settled']);
        self::assertSame(7, $first['periods_remaining']);
        self::assertFalse($first['complete']);

        // The five settled are the five oldest, which is what makes the walk resumable rather than
        // arbitrary.
        $settled = LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('state', '!=', LegalAuditPeriod::NOT_ATTEMPTED)
            ->orderBy('period_start')
            ->pluck('period_key')
            ->all();
        self::assertSame(['2025-01', '2025-02', '2025-03', '2025-04', '2025-05'], $settled);

        $second = $audit->advance($run->fresh() ?? $run, budget: 5);
        self::assertSame(5, $second['periods_settled']);
        self::assertSame(2, $second['periods_remaining']);

        $third = $audit->advance($run->fresh() ?? $run, budget: 5);
        self::assertSame(2, $third['periods_settled'], 'the last pass settles only what is left');
        self::assertTrue($third['complete']);
        self::assertSame(LegalAuditRun::COMPLETE, $run->fresh()?->state);

        // And a pass on a finished run does nothing rather than starting again.
        $fourth = $audit->advance($run->fresh() ?? $run, budget: 5);
        self::assertSame(0, $fourth['periods_settled']);
    }

    /** An abandoned sweep leaves the periods nobody reached recorded as not attempted. */
    #[Test]
    public function an_abandoned_run_leaves_unreached_periods_as_not_attempted(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '100.000', date: '2025-06-15');

        $this->resolveScope();
        $audit = new HistoricalAudit;
        [$run] = $audit->open($entity, AuditPeriod::MONTH, '2025-01-01', '2025-12-31', null);
        self::assertInstanceOf(LegalAuditRun::class, $run);

        $audit->advance($run, budget: 3);
        $run->forceFill(['state' => LegalAuditRun::ABANDONED])->save();

        self::assertSame(9, LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('state', LegalAuditPeriod::NOT_ATTEMPTED)
            ->count());

        // None of the nine carries a result it could be mistaken for having.
        self::assertSame(0, LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('state', LegalAuditPeriod::NOT_ATTEMPTED)
            ->where(fn ($q) => $q->where('findings_count', '>', 0)->orWhereNotNull('settled_at'))
            ->count());
    }

    /** The caller's window is widened to whole periods, and the run says both what it was asked. */
    #[Test]
    public function a_partial_period_is_widened_to_a_whole_one_and_the_run_records_both_windows(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        $this->resolveScope();
        $audit = new HistoricalAudit;
        [$run] = $audit->open($entity, AuditPeriod::MONTH, '2025-01-15', '2025-03-10', null);

        self::assertInstanceOf(LegalAuditRun::class, $run);
        self::assertSame('2025-01-01', $run->scope_from?->toDateString());
        self::assertSame('2025-03-31', $run->scope_to?->toDateString());
        self::assertSame('2025-01-15', $run->requested_from?->toDateString());
        self::assertSame('2025-03-10', $run->requested_to?->toDateString());
        self::assertSame(3, (int) $run->periods_total);
    }

    /** A sweep nobody could bound is refused with the count rather than written. */
    #[Test]
    public function an_unreasonable_window_is_refused_with_its_period_count(): void
    {
        $entity = $this->entity();

        $this->resolveScope();
        [$run, $problems] = (new HistoricalAudit)->open($entity, AuditPeriod::MONTH, '1900-01-01', '2025-12-31', null);

        self::assertNull($run);
        self::assertSame(['too_many_periods:1512'], $problems);
        self::assertSame(0, LegalAuditRun::query()->withoutLegalEntityScope()->count());
    }

    // ── Isolation, privacy and vocabulary ─────────────────────────────────────────────

    /**
     * A second company on a second Odoo connection, linked to a different entity, contributes
     * nothing — and the finding's scope names the connections it did read.
     *
     * The failure this catches is the one that matters most in this codebase: a sum over
     * `company_id` with the entity filter forgotten reads another business's books and reports the
     * difference as this one's.
     */
    #[Test]
    public function another_entitys_company_on_another_connection_is_not_read_and_the_scope_says_which_was(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        [, $new] = $this->twoDatedRates();

        // This entity's own sale: 1,000 at 5% recorded, against a law that says 10%.
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-06-15');

        // A second connection, a second company, a second legal entity — and a large sale in it.
        [$otherConnection, $otherCompany] = $this->seedCompanies();
        $other = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Somebody Else Trading LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);
        $this->link($other, 'verified', (int) $otherCompany->id);
        $this->aSale(
            connectionId: (int) $otherConnection->id,
            companyId: (int) $otherCompany->id,
            moveType: 'out_invoice',
            base: '900000.000',
            tax: '45000.000',
            date: '2025-06-15',
        );

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2025-01-01', '2025-12-31');

        $finding = LegalAuditFinding::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('finding_type', FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE)
            ->firstOrFail();

        // 1,000 at 10% is 100; 50 was recorded; the difference is 50. The other business's 900,000
        // appears nowhere — and if the company filter were dropped the estimate would be 90,100.
        self::assertSame('50.000', $finding->figures['tax_recorded']);
        self::assertSame('100.000', $finding->figures['tax_estimated']);
        self::assertSame([(int) $new->id], array_map(intval(...), $finding->rule_version_ids));

        // The scope names this entity's company and its one connection, and neither of the other's.
        self::assertSame([$this->companyId], $finding->scope['company_ids']);
        self::assertSame([$this->connectionId], $finding->scope['odoo_connection_ids']);
        self::assertNotContains((int) $otherCompany->id, $finding->scope['company_ids']);
        self::assertNotContains((int) $otherConnection->id, $finding->scope['odoo_connection_ids']);
    }

    /**
     * Nothing a person typed into Odoo reaches a stored finding.
     *
     * The owner's privacy rule: raw sensitive evidence values do not travel through stored rule
     * traces, ordinary API responses, logs, reports, exports or AI tools. Evidence here is
     * references and counts, so a reader goes and opens the document under whatever permission that
     * costs rather than reading its contents out of an audit row.
     */
    #[Test]
    public function a_stored_finding_carries_references_and_never_the_words_on_the_document(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates();

        $customer = $this->aCustomer($this->connectionId, $this->companyId, country: 'AE');
        $product = $this->aProduct($this->connectionId, category: 'Distinctive Category Name');

        $this->sale(
            base: '1000.000',
            tax: '50.000',
            date: '2025-06-15',
            on: ['customer' => $customer, 'product' => $product],
        );

        $run = $this->sweep($entity, AuditPeriod::YEAR, '2025-01-01', '2025-12-31');

        $stored = LegalAuditFinding::query()->where('legal_audit_run_id', $run->id)->get();
        self::assertNotEmpty($stored);

        foreach ($stored as $finding) {
            $serialised = json_encode([
                $finding->evidence, $finding->scope, $finding->figures,
                $finding->methodology, $finding->methodology_ar,
                $finding->remediation, $finding->remediation_ar,
            ], JSON_UNESCAPED_UNICODE);

            self::assertIsString($serialised);
            self::assertStringNotContainsString('Distinctive Category Name', $serialised);
            self::assertStringNotContainsString('Fixture customer', $serialised);
            self::assertStringNotContainsString('Fixture line', $serialised);
            self::assertStringNotContainsString('INV-', $serialised);
        }
    }

    /**
     * R11.26: no finding of this engine is worded as proof of misconduct, and none of it reads as an
     * audit opinion.
     *
     * Over every type's own description and over every stored finding's text, in both languages. The
     * prohibited words are the owner's own: fraud, forgery, evasion, and the vocabulary of assurance.
     */
    #[Test]
    public function no_finding_is_worded_as_fraud_or_as_an_audit_opinion(): void
    {
        $forbidden = [
            'fraud', 'fraudulent', 'evasion', 'embezzle', 'misconduct', 'illegal', 'guilty',
            'audit opinion', 'assurance', 'certified', 'certify', 'sign-off', 'signed off',
            'تزوير', 'احتيال', 'تهرب', 'اختلاس', 'رأي تدقيق', 'شهادة تدقيق', 'مصادقة',
        ];

        $texts = [];

        foreach (FindingType::ALL as $type) {
            $described = FindingType::describe($type);
            $texts[] = $described['en'];
            $texts[] = $described['ar'];
        }

        foreach (FindingConfidence::ALL as $confidence) {
            $described = FindingConfidence::describe($confidence);
            $texts[] = $described['en'];
            $texts[] = $described['ar'];
        }

        // And the real thing: the sentences actually written onto a finding by a real run.
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates(oldTo: '2025-02-28', newFrom: '2025-03-01');
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-03-10');
        $run = $this->sweep($entity, AuditPeriod::QUARTER, '2025-01-01', '2025-06-30');
        $findings = LegalAuditFinding::query()->where('legal_audit_run_id', $run->id)->get();
        self::assertNotEmpty($findings);

        foreach ($findings as $finding) {
            $texts[] = (string) $finding->methodology;
            $texts[] = (string) $finding->methodology_ar;
            $texts[] = (string) $finding->remediation;
            $texts[] = (string) $finding->remediation_ar;
        }

        foreach (LegalAuditPeriod::query()->where('legal_audit_run_id', $run->id)->get() as $period) {
            $texts[] = (string) $period->reason;
            $texts[] = (string) $period->reason_ar;
        }

        self::assertGreaterThan(20, count($texts), 'the fixture must actually have produced text to check');

        foreach ($texts as $text) {
            foreach ($forbidden as $word) {
                self::assertStringNotContainsStringIgnoringCase(
                    $word,
                    $text,
                    'a §11 finding may not use the word "'.$word.'"',
                );
            }
        }
    }

    /**
     * The audit writes nothing to the mirror.
     *
     * R11.25's acceptance, asserted rather than asserted-in-a-docblock: the row counts and the
     * stored values of every mirrored table the audit reads are identical before and after a sweep.
     */
    #[Test]
    public function a_sweep_modifies_no_mirrored_row(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->twoDatedRates();
        $this->sale(base: '1000.000', tax: '50.000', date: '2025-06-15');

        $mirrored = ['invoices', 'invoice_items', 'invoice_taxes', 'partners', 'products', 'companies'];
        $before = [];

        foreach ($mirrored as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        $this->sweep($entity, AuditPeriod::YEAR, '2025-01-01', '2025-12-31');

        foreach ($mirrored as $table) {
            self::assertSame(
                $before[$table],
                DB::table($table)->orderBy('id')->get()->toJson(),
                $table.' was modified by an audit that is supposed to read only',
            );
        }
    }

    // ── A comparison that was not made is never a clean period ────────────────────────

    /**
     * The books charged 5% on both sales and the approved rate reaches one of them.
     *
     * Subtracting the estimate from the recorded tax gives 20, all of it the sale no rate was
     * settled on. Filed as "recorded tax differs from the rule in force" it would accuse a business
     * that charged exactly what the law says, so the gap is the finding and there is no difference.
     */
    #[Test]
    public function an_estimate_over_part_of_the_sales_reports_the_gap_and_never_a_difference(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->rateForFoodOnly();

        $this->sale(base: '1000.000', tax: '50.000', date: '2026-02-10', on: ['product' => $this->aProduct($this->connectionId, category: 'All / Food')]);
        $this->sale(base: '400.000', tax: '20.000', date: '2026-02-11', on: ['product' => $this->aProduct($this->connectionId, category: null)]);

        $run = $this->sweep($entity, AuditPeriod::QUARTER, '2026-01-01', '2026-03-31');
        $finding = $this->onlyFindingOf($run, '2026-Q1');

        self::assertSame(FindingType::SALES_WITHOUT_A_DECIDED_RATE, $finding->finding_type);
        self::assertSame(FindingConfidence::INCOMPLETE_EVIDENCE, $finding->confidence);
        self::assertSame('400.000', $finding->figures['sales_base_without_a_decided_rate']);
        self::assertSame('1000.000', $finding->figures['sales_base_at_a_decided_rate']);
        self::assertArrayNotHasKey('difference', $finding->figures);
        self::assertSame(1, $finding->evidence[0]['sale_shapes_undecided']);
        self::assertSame(2, $finding->evidence[0]['sale_shapes']);
    }

    /**
     * A sale and its credit note, on goods no rate covers. Worth nought, and still never compared.
     *
     * A test on the amount files this quarter as examined with nothing wrong.
     */
    #[Test]
    public function a_kind_of_sale_that_was_credited_back_to_nought_is_still_reported_as_uncompared(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->rateForFoodOnly();

        $food = $this->aProduct($this->connectionId, category: 'All / Food');
        $other = $this->aProduct($this->connectionId, category: null);

        $this->sale(base: '1000.000', tax: '50.000', date: '2026-02-10', on: ['product' => $food]);
        $this->sale(base: '400.000', tax: '20.000', date: '2026-02-11', on: ['product' => $other]);
        $this->aSale($this->connectionId, $this->companyId, 'out_refund', '400.000', '20.000', sign: -1, date: '2026-02-12', on: ['product' => $other]);

        $run = $this->sweep($entity, AuditPeriod::QUARTER, '2026-01-01', '2026-03-31');
        $finding = $this->onlyFindingOf($run, '2026-Q1');

        self::assertSame(FindingType::SALES_WITHOUT_A_DECIDED_RATE, $finding->finding_type);
        self::assertSame('0.000', $finding->figures['sales_base_without_a_decided_rate']);
    }

    /** A rate in force and no sale to apply it to. The reason is the tax engine's own, and carried. */
    #[Test]
    public function a_period_with_nothing_to_compare_is_not_checked_and_says_what_was_missing(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->rateForFoodOnly();

        // January holds a document, so the mirror reaches back this far; February to March hold none.
        $this->sale(base: '1000.000', tax: '50.000', date: '2026-01-10', on: ['product' => $this->aProduct($this->connectionId, category: 'All / Food')]);

        $run = $this->sweep($entity, AuditPeriod::MONTH, '2026-01-01', '2026-02-28');
        $period = $this->period($run, '2026-02');

        self::assertSame(LegalAuditPeriod::EXAMINED, $this->period($run, '2026-01')->state);
        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $period->state);
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $period->unavailable_reason);
        self::assertSame('There are no posted sales in this period for a rate to apply to.', $period->reason);
        self::assertStringContainsString('لا توجد مبيعات', (string) $period->reason_ar);
    }

    /**
     * The quarter the business is in the middle of.
     *
     * Its invoices are still being written. "Examined, nothing found" would go on saying so after
     * the rest of them arrive, on a run nobody re-opens.
     */
    #[Test]
    public function a_period_that_has_not_ended_is_not_reported_as_examined(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->rateForFoodOnly();
        $this->sale(base: '1000.000', tax: '50.000', date: '2026-01-10', on: ['product' => $this->aProduct($this->connectionId, category: 'All / Food')]);

        $this->travelTo('2026-03-31 09:00:00');
        $open = $this->sweep($entity, AuditPeriod::QUARTER, '2026-01-01', '2026-03-31');

        self::assertSame(LegalAuditPeriod::NOT_CHECKED, $this->period($open, '2026-Q1')->state);
        self::assertSame(Unavailable::NOT_YET_MEASURED, $this->period($open, '2026-Q1')->unavailable_reason);

        // The first morning after it ended.
        $this->travelTo('2026-04-01 09:00:00');
        $closed = $this->sweep($entity, AuditPeriod::QUARTER, '2026-01-01', '2026-03-31');

        self::assertSame(LegalAuditPeriod::EXAMINED, $this->period($closed, '2026-Q1')->state);
    }

    /**
     * Two versions of one rate nobody linked, beside a second rate that is perfectly clear.
     *
     * The clear one still estimates its own sales, and that estimate against the whole of the
     * recorded tax is a number about the unresolved rule rather than about the business.
     */
    #[Test]
    public function an_unresolved_rule_is_the_finding_and_the_rates_left_over_are_compared_with_nothing(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');

        // The clear one: 5% on food. The other rate, on everything, has two versions and no link.
        $this->rateForFoodOnly(topic: 'customs_and_trade');
        [$old, $new] = $this->twoDatedRates(oldFrom: '2026-01-01', oldTo: '2026-12-31', newFrom: '2026-01-01');
        LegalRuleVersion::query()->whereKey($old->id)->update(['superseded_by_id' => null]);

        $this->sale(base: '1000.000', tax: '50.000', date: '2026-02-10', on: ['product' => $this->aProduct($this->connectionId, category: 'All / Food')]);
        $this->sale(base: '400.000', tax: '20.000', date: '2026-02-11', on: ['product' => $this->aProduct($this->connectionId, category: null)]);

        $run = $this->sweep($entity, AuditPeriod::QUARTER, '2026-01-01', '2026-03-31');
        $finding = $this->onlyFindingOf($run, '2026-Q1');

        self::assertSame(FindingType::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD, $finding->finding_type);
        self::assertSame([(int) $old->id, (int) $new->id], array_map(intval(...), $finding->rule_version_ids));
        self::assertSame([], $finding->figures);
        self::assertSame(LegalAuditPeriod::EXAMINED, $this->period($run, '2026-Q1')->state);
    }

    /**
     * A finding is written before its period is marked settled, so a pass that dies in between must
     * take the finding with it — or the next call finds the period still due and writes it again.
     */
    #[Test]
    public function a_pass_that_fails_part_way_leaves_nothing_behind_and_the_next_one_records_each_finding_once(): void
    {
        $entity = $this->entity();
        $this->link($entity, 'verified');
        $this->rateForFoodOnly();

        foreach (['2026-01-10', '2026-02-10'] as $date) {
            $this->sale(base: '1000.000', tax: '40.000', date: $date, on: ['product' => $this->aProduct($this->connectionId, category: 'All / Food')]);
        }

        $this->resolveScope();
        $audit = new HistoricalAudit;
        [$run] = $audit->open($entity, AuditPeriod::MONTH, '2026-01-01', '2026-02-28');
        self::assertInstanceOf(LegalAuditRun::class, $run);

        $settled = 0;
        $armed = true;
        DB::listen(static function ($query) use (&$settled, &$armed): void {
            if ($armed && str_starts_with($query->sql, 'update "legal_audit_periods"') && ++$settled === 2) {
                throw new \RuntimeException('the worker was killed here');
            }
        });

        try {
            $audit->advance($run);
            self::fail('the pass was supposed to die on its second period');
        } catch (\RuntimeException $death) {
            self::assertSame('the worker was killed here', $death->getMessage());
        }

        $armed = false;
        self::assertSame(0, LegalAuditFinding::query()->where('legal_audit_run_id', $run->id)->count());
        self::assertSame(2, $run->fresh()?->periodsNotAttempted());

        $audit->advance($run->fresh() ?? $run);

        self::assertSame(
            ['2026-01', '2026-02'],
            LegalAuditFinding::query()->where('legal_audit_run_id', $run->id)->orderBy('id')->get()
                ->map(static fn (LegalAuditFinding $finding): string => $finding->affectedPeriodKeys()[0])->all(),
        );
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** 5% on food and nothing recorded about anything else, in force through 2026. */
    private function rateForFoodOnly(string $topic = 'value_added_tax'): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.reduced',
            packCode: 'AE.vat',
            topic: $topic,
            expression: ['compare' => ['input' => 'where', 'op' => '=', 'value' => 'All / Food']],
            inputs: ['where' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SALE,
                'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]],
        );
    }

    /** The one finding a period produced. Two is a different answer, so two fails here. */
    private function onlyFindingOf(LegalAuditRun $run, string $key): LegalAuditFinding
    {
        $found = LegalAuditFinding::query()->where('legal_audit_period_id', $this->period($run, $key)->id)->get();
        self::assertCount(1, $found, $found->pluck('finding_type')->implode(', '));

        return $found->sole();
    }

    /** Open a run and settle every period in it, which is what a caller with time does. */
    private function sweep(LegalEntity $entity, string $frequency, string $from, string $to): LegalAuditRun
    {
        // The engine's own reads go through `LegalEntityScope`, which fails closed — so a sweep has
        // to be run by somebody who reaches the entity, exactly as the route will. Resolving it here
        // rather than opting the engine out of the scope is the point: a second defence that costs
        // nothing, and one that would catch a later caller which forgot to resolve anything.
        $this->resolveScope();

        $audit = new HistoricalAudit;
        [$run, $problems] = $audit->open($entity, $frequency, $from, $to, null);

        self::assertSame([], $problems, 'the sweep was refused');
        self::assertInstanceOf(LegalAuditRun::class, $run);

        // Bounded passes until there is nothing left, so the test exercises the resumable path
        // rather than a convenience method that does it all at once.
        $guard = 0;

        while ($run->fresh()?->state === LegalAuditRun::OPEN && $guard++ < 50) {
            $audit->advance($run->fresh() ?? $run);
        }

        return $run->fresh() ?? $run;
    }

    /** The reader whose legal-entity scope the sweep runs under. */
    private function reader(): User
    {
        if ($this->reader === null) {
            $this->reader = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_OBLIGATIONS,
                Permissions::FINANCE_VIEW_TAX,
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
                Permissions::TAX_VIEW_EXPOSURE,
                Permissions::TAX_PREPARE_CALCULATIONS,
            ], [$this->companyId]);
        }

        return $this->reader;
    }

    private function resolveScope(): void
    {
        app(LegalEntityContext::class)->resolveAll($this->reader()->fresh());
    }

    private function period(LegalAuditRun $run, string $key): LegalAuditPeriod
    {
        $period = LegalAuditPeriod::query()
            ->where('legal_audit_run_id', $run->id)
            ->where('period_key', $key)
            ->first();

        self::assertInstanceOf(LegalAuditPeriod::class, $period, "no period {$key} in this run");

        return $period;
    }

    /**
     * Two activated versions of ONE rate rule: the first dated to a closed window, the second
     * superseding it from the day after.
     *
     * This is the fixture the critical test rests on, and every step of the ceremony is forced by a
     * database constraint rather than chosen:
     *
     * - the pack version's own window has to cover both years, or `RulesInForce` finds no pack at
     *   all for the earlier date;
     * - both rule versions have to be recorded **before** the pack version is published, because the
     *   registry refuses a rule added to a published pack version — an active pack version's content
     *   is what a reviewer approved;
     * - the first version's `effective_to` has to be set when it is *recorded*, because
     *   `legal_rule_versions_active_is_frozen` raises on any change to the dates of an active row;
     * - the second has to name `supersedes_id`, because `activate()` refuses a second live version
     *   of one rule that does not supersede the first.
     *
     * @return array{0: LegalRuleVersion, 1: LegalRuleVersion}
     */
    private function twoDatedRates(
        string $oldRate = '5',
        string $newRate = '10',
        string $oldFrom = '2024-01-01',
        string $oldTo = '2024-12-31',
        string $newFrom = '2025-01-01',
    ): array {
        $rules = app(LegalRuleRegistry::class);
        $packVersion = $this->packVersionCovering('2023-01-01');

        /** @var CountryPack $pack */
        $pack = $packVersion->pack;

        [$rule, $problems] = $rules->createRule($pack, [
            'key' => 'vat.standard',
            'kind' => RuleOutcome::RATE,
            'title' => 'Standard rate',
            'title_ar' => 'النسبة القياسية',
        ], $this->ruleCurator());
        self::assertSame([], $problems, 'createRule');

        /** @var LegalRule $rule */
        $old = $this->activateVersion($rule, $packVersion, '2024.01', $oldRate, $oldFrom, $oldTo, null);
        $new = $this->activateVersion($rule, $packVersion, '2025.01', $newRate, $newFrom, null, (int) $old->id);

        $this->publishPackVersion($packVersion);

        return [$old->fresh() ?? $old, $new->fresh() ?? $new];
    }

    /** A real pack whose one version is in force from before the earliest audited period. */
    private function packVersionCovering(string $from): CountryPackVersion
    {
        $packs = app(CountryPackRegistry::class);

        [$pack, $problems] = $packs->createPack([
            'jurisdiction_id' => $this->jurisdiction->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat.history',
            'title' => 'Historical fixture pack',
            'title_ar' => 'حزمة اختبارية تاريخية',
        ], $this->ruleCurator());
        self::assertSame([], $problems, 'createPack');

        /** @var CountryPack $pack */
        [$version, $problems] = $packs->recordVersion($pack, [
            'version_label' => '2023.01',
            'effective_from' => $from,
        ], $this->ruleCurator());
        self::assertSame([], $problems, 'recordVersion(pack)');

        /** @var CountryPackVersion $version */
        return $version;
    }

    /** Record, review, cite, request and decide one rule version — the only path to `active`. */
    private function activateVersion(
        LegalRule $rule,
        CountryPackVersion $packVersion,
        string $label,
        string $rate,
        string $from,
        ?string $to,
        ?int $supersedes,
    ): LegalRuleVersion {
        $rules = app(LegalRuleRegistry::class);

        [$version, $problems] = $rules->recordVersion($rule, $packVersion, [
            'version_label' => $label,
            'expression' => ['always' => true],
            'inputs' => [],
            'outcome' => ['rate' => $rate, 'unit' => 'percent'],
            'cases' => RuleCase::withNothingOnRecord(),
            'effective_from' => $from,
            'effective_to' => $to,
            'supersedes_id' => $supersedes,
        ], $this->ruleCurator());
        self::assertSame([], $problems, 'recordVersion(rule '.$label.')');

        /** @var LegalRuleVersion $version */
        $rules->cite($version, (int) $this->acceptedSourceText()->id, 'Article 1');
        $rules->markVersion($version, LegalRuleVersion::REVIEWED, $this->ruleCurator());
        $version = $version->fresh() ?? $version;

        [$approval] = $rules->requestActivation($version, $this->ruleCurator());
        self::assertNotNull($approval, 'requestActivation('.$label.')');

        [$active, $problems] = $rules->activate(
            $version,
            $this->ruleApprover(),
            (int) $this->decideApproval($approval)->id,
        );
        self::assertSame([], $problems, 'activate('.$label.')');

        /** @var LegalRuleVersion $active */
        return $active;
    }

    private function entity(?string $currency = 'KWD', ?string $formation = null): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Historical Audit Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => $currency,
            'formation_date' => $formation,
        ]);

        // An explicit grant rather than the company-derived default, so that a test about an
        // entity with no verified company link still has a reader who reaches the entity. Without
        // it the scope would be empty for exactly those cases and the test would be asserting
        // "fails closed" when it means to assert "says why it could not check".
        UserLegalEntityAccess::query()->create([
            'user_id' => $this->reader()->id,
            'legal_entity_id' => $entity->id,
        ]);

        return $entity;
    }

    private function link(LegalEntity $entity, string $state, ?int $companyId = null): void
    {
        $companyId ??= $this->companyId;

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            'link_state' => $state,
            'verified_by' => $state === 'verified' ? $this->userWithEverything()->id : null,
            'verified_at' => $state === 'verified' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }

    /** @param  array{product?: ?int, customer?: ?int, fiscal_position?: ?int}  $on */
    private function sale(string $base, ?string $tax, string $date, array $on = []): void
    {
        $this->aSale(
            connectionId: $this->connectionId,
            companyId: $this->companyId,
            moveType: 'out_invoice',
            base: $base,
            tax: $tax,
            date: $date,
            on: $on,
        );
    }
}
