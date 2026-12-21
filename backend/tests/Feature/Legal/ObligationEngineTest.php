<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Obligations\ObligationMerge;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Jobs\EvaluateLegalObligations;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an entity owes, and the four ways that answer must not be wrong.
 *
 * §9 asks for an applicability engine with "explicit applicability yes/no/unknown and reasons, with no
 * implicit conversion of unknown to not applicable", deduplication on a stated key, compliance that
 * "requires evidence", and the preservation of "obligations already filed under historical versions".
 * Each of those is a way the engine could quietly lie, and each has tests here:
 *
 * - an obligation nobody can decide appears as unknown — not as absent, and not as inapplicable;
 * - running the engine twice writes nothing the second time;
 * - a filed obligation is not touched by a later run, whatever the law now says;
 * - nothing derived is ever called compliant, and the database refuses it without evidence anyway.
 */
final class ObligationEngineTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    private ?User $approver = null;

    private ?LegalEntity $entity = null;

    #[Test]
    public function a_rule_that_applies_puts_the_entity_under_a_pending_duty(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(1, $summary['considered']);
        self::assertSame(1, $summary['recorded']);
        self::assertSame([], $summary['declined']);

        $obligation = $this->only();

        self::assertSame('yes', $obligation->applicability);
        self::assertSame(LegalObligation::PENDING, $obligation->compliance_status);
        self::assertSame(LegalObligation::DRAFT, $obligation->lifecycle_state);
        self::assertSame(LegalObligation::DERIVED, $obligation->origin);
        self::assertSame('value_added_tax:vat.return', $obligation->obligation_key);
        self::assertSame('2026-Q4', $obligation->period_key);
        self::assertSame('2026-10-01', $obligation->period_start?->toDateString());
        self::assertSame('2026-12-31', $obligation->period_end?->toDateString());
        self::assertSame('periodic', $obligation->recurrence);

        // The version that decided it, named on the row. §9 wants an obligation traceable to the law
        // it came from, and "the active version of that rule" is not the same claim a year later.
        self::assertNotNull($obligation->determined_rule_version_id);
        self::assertNotNull($obligation->determined_at);

        // No deadline, because no rule stated one. M3b links a `due_date` rule; until then the
        // obligation says which period it covers and nothing about when it is due.
        self::assertNull($obligation->due_on);
        self::assertNull($obligation->due_timezone);
    }

    // ------------------------------------------------------------------ one bad rule, isolated

    /**
     * Corrupt a stored active rule version the only way the product cannot: straight past the
     * registry and past the freeze trigger.
     *
     * `premier_rule_version_is_immutable()` refuses an UPDATE to an active version's `expression`,
     * which is the whole point of it — so this drops the trigger for one statement and restores it.
     * That is not a hole in the product: it is how a row gets into the state `RuleEvaluator`'s own
     * docblock describes as *"changed outside the registry"*, which is the only state these tests
     * are about. A disk fault, a hand-edited backup and a bad restore all reach the same place.
     *
     * @param  array<string, mixed>  $expression
     */
    private function corrupt(LegalRuleVersion $version, array $expression): void
    {
        DB::unprepared('alter table legal_rule_versions disable trigger legal_rule_versions_active_is_frozen');

        try {
            DB::table('legal_rule_versions')->where('id', $version->id)
                ->update(['expression' => json_encode($expression)]);
        } finally {
            DB::unprepared('alter table legal_rule_versions enable trigger legal_rule_versions_active_is_frozen');
        }
    }

    #[Test]
    public function one_corrupted_rule_does_not_abort_the_entity_whole_evaluation(): void
    {
        // The defect, and the only test that would have caught it. Before this,
        // `ObligationEngine` had no `catch` anywhere in the file and `RuleEvaluator::evaluate()`
        // throws on a stored rule that no longer validates — so one corrupted row unwound
        // `evaluateEntity()` entirely and **every obligation after it, in every jurisdiction, was
        // never evaluated at all**. Nothing was recorded for them, so the entity's list came back
        // shorter and cleaner than the truth, which is §4's false clean bill reached by omission.
        $broken = $this->activeFilingRule(
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
            ruleOverrides: ['key' => 'vat.return'],
        );

        $sound = $this->activeFilingRule(
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
            packOverrides: ['code' => 'AE.wht', 'topic' => 'withholding_tax', 'title' => 'Withholding tax'],
            ruleOverrides: ['key' => 'wht.return'],
        );

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->corrupt($broken, ['compare' => ['input' => 'nobody_declared_this', 'op' => '>=', 'value' => 1]]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // Both rules were considered, and the sound one produced its obligation.
        self::assertSame(2, $summary['considered']);
        self::assertFalse($summary['complete'], 'the walk did not cover everything and says so');

        $keys = $this->obligations()->pluck('obligation_key')->sort()->values()->all();

        self::assertSame(['value_added_tax:vat.return', 'withholding_tax:wht.return'], $keys);

        /** @var LegalObligation $good */
        $good = $this->obligations()->where('obligation_key', 'withholding_tax:wht.return')->firstOrFail();

        self::assertSame('yes', $good->applicability, 'the sound rule was answered in full');
        self::assertSame(LegalObligation::PENDING, $good->compliance_status);

        self::assertNotNull($sound->id);
    }

    #[Test]
    public function a_corrupted_rule_obligation_is_recorded_unknown_rather_than_left_out(): void
    {
        // Recorded, not declined. A declined rule writes no row, and a row that is not there is an
        // obligation the Control Tower does not count — so the silent omission would survive the
        // fix. §9 forbids converting unknown to not-applicable and this is the quietest form of it.
        $version = $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->corrupt($version, ['compare' => ['input' => 'nobody_declared_this', 'op' => '>=', 'value' => 1]]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('unknown', $obligation->applicability);
        self::assertSame(LegalObligation::UNKNOWN, $obligation->compliance_status, 'never compliant');
        self::assertFalse($obligation->appliesTo(), 'and not applicable either, which is the point');

        // The reason is in the trace a reader opens, in the shape every other trace has.
        $reason = is_array($obligation->applicability_reason) ? $obligation->applicability_reason : [];

        self::assertSame(
            RuleVerdict::COULD_NOT_BE_EVALUATED,
            $reason['trace']['reason'] ?? null,
        );
        self::assertSame([RuleVerdict::COULD_NOT_BE_EVALUATED], $reason['refused'] ?? null);

        // And the walk names the rule, so a curator can fix that one and re-run.
        self::assertCount(1, $summary['incomplete']);
        self::assertSame('vat.return', $summary['incomplete'][0]['rule']);
        self::assertSame(RuleVerdict::COULD_NOT_BE_EVALUATED, $summary['incomplete'][0]['reason']);
    }

    #[Test]
    public function the_recorded_reason_carries_no_exception_message(): void
    {
        // Privacy-safe by construction. The exception's message names the validation problems, and a
        // future one could quote a value — while this string is stored in
        // `legal_obligations.applicability_reason`, which ordinary API responses serve. The class is
        // recorded in the walk's own summary for a curator; the message is recorded nowhere.
        $version = $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->corrupt($version, ['compare' => ['input' => 'a_telling_input_name', 'op' => '>=', 'value' => 1]]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $stored = (string) json_encode($this->only()->applicability_reason);

        self::assertStringNotContainsString('a_telling_input_name', $stored);
        self::assertStringNotContainsString('Refusing to evaluate', $stored);
        self::assertStringNotContainsString('undeclared_input', $stored);

        // The summary names the exception's class and not its message either.
        self::assertSame(InvalidArgumentException::class, $summary['incomplete'][0]['exception']);
        self::assertArrayNotHasKey('message', $summary['incomplete'][0]);
    }

    #[Test]
    public function fixing_the_rule_and_running_again_replaces_the_unknown(): void
    {
        // The controlled retry. The walk is keyed by entity, jurisdiction, obligation key and
        // period, so re-running after a curator repairs the rule refreshes the same row rather than
        // leaving an unknown beside a new answer — which is what `deriveOrRefresh` is for.
        $version = $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->corrupt($version, ['compare' => ['input' => 'nobody_declared_this', 'op' => '>=', 'value' => 1]]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame('unknown', $this->only()->applicability);

        $this->corrupt($version, ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);

        $again = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertTrue($again['complete'], 'the walk now covers everything');
        self::assertSame([], $again['incomplete']);
        self::assertSame(1, $this->obligations()->count(), 'the same row, refreshed');
        self::assertSame('yes', $this->only()->applicability);
    }

    #[Test]
    public function a_walk_with_nothing_wrong_says_it_is_complete(): void
    {
        // The other side of the flag, so that `complete` is read as a fact about the walk rather
        // than as a field nobody sets.
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertTrue($summary['complete']);
        self::assertSame([], $summary['declined']);
        self::assertSame([], $summary['incomplete']);
    }

    #[Test]
    public function a_rule_that_does_not_apply_is_recorded_as_not_applicable_resting_on_a_no(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 3]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('no', $obligation->applicability);
        self::assertSame(LegalObligation::NOT_APPLICABLE, $obligation->compliance_status);
        self::assertFalse($obligation->appliesTo());
        self::assertFalse($obligation->isUnknown());
    }

    #[Test]
    public function a_rule_nobody_can_answer_is_unknown_and_never_not_applicable(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]]);

        // No headcount recorded. The threshold cannot be evaluated, and the only honest answer is
        // that nobody knows — §9's "no implicit conversion of unknown to not applicable", and §4's
        // "No coverage means unknown, not 100% compliance".
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('unknown', $obligation->applicability);
        self::assertTrue($obligation->isUnknown());
        self::assertSame(LegalObligation::UNKNOWN, $obligation->compliance_status);
        self::assertNotSame(LegalObligation::NOT_APPLICABLE, $obligation->compliance_status);

        // And it says what is missing, by name, so a person can act on it instead of guessing.
        $reason = $obligation->applicability_reason;

        self::assertIsArray($reason);
        self::assertSame(['staff'], $reason['missing']);
        self::assertSame(['staff' => 'nobody_recorded_it'], $reason['gaps']);
    }

    #[Test]
    public function an_unknown_obligation_is_present_rather_than_left_out(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // The failure mode this guards is quieter than a wrong status: an engine that skipped what it
        // could not decide would leave a clean-looking list, and §4's Control Tower would count a
        // denominator that silently excluded every obligation nobody had the facts for.
        self::assertSame(1, $this->obligations()->count());
        self::assertSame(
            1,
            $this->obligations()->where('compliance_status', LegalObligation::UNKNOWN)->count(),
        );
    }

    #[Test]
    public function running_the_engine_again_changes_nothing(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $first = $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        self::assertSame(1, $first['recorded']);

        $before = $this->only();
        $stamp = $before->updated_at?->toDateTimeString();
        $determined = $before->determined_at?->toDateTimeString();

        $second = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // M3's acceptance criterion, as a fact rather than a claim: "scheduled evaluations are
        // idempotent". Not merely "produces no duplicate" — it does not write at all.
        self::assertSame(0, $second['recorded']);
        self::assertSame(0, $second['refreshed']);
        self::assertSame(1, $second['unchanged']);
        self::assertSame(1, $this->obligations()->count());

        $after = $this->only();

        self::assertSame($before->id, $after->id);
        self::assertSame($stamp, $after->updated_at?->toDateTimeString());
        self::assertSame($determined, $after->determined_at?->toDateTimeString());
    }

    #[Test]
    public function a_changed_fact_refreshes_the_obligation_rather_than_duplicating_it(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        self::assertSame('unknown', $this->only()->applicability);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 80]);

        $second = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(1, $second['refreshed']);
        self::assertSame(1, $this->obligations()->count());
        self::assertSame('yes', $this->only()->applicability);
        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status);
    }

    #[Test]
    public function an_obligation_already_filed_is_left_exactly_as_it_was(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $filed = $this->only();
        $this->obligations()->whereKey($filed->id)->update([
            'lifecycle_state' => LegalObligation::SUBMITTED,
            'applicability' => 'yes',
        ]);

        // The law changes: the same rule now needs fifty staff, and this entity has seven. A naive
        // refresh would rewrite the filed row to say the return never applied — §9's "Preserve
        // obligations already filed under historical versions", broken in one update statement.
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 2], from: '2026-12-01');

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(1, $summary['left_as_filed']);
        self::assertSame(0, $summary['refreshed']);
        self::assertSame(
            ['already_filed:'.LegalObligation::SUBMITTED],
            array_column($summary['declined'], 'reason'),
        );

        $after = $this->only();

        self::assertSame(LegalObligation::SUBMITTED, $after->lifecycle_state);
        self::assertSame('yes', $after->applicability);
        self::assertTrue($after->wasFiled());
    }

    #[Test]
    public function a_reviewers_status_survives_a_re_run_but_an_untouched_one_follows_the_law(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 80]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status);

        // Somebody picks the work up and marks it as being looked at.
        $this->obligations()->whereKey($this->only()->id)->update([
            'lifecycle_state' => LegalObligation::IN_PROGRESS,
            'compliance_status' => LegalObligation::UNDER_REVIEW,
        ]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // A nightly job that reset this to `pending` every night would make the status useless, and
        // would be reporting its own opinion as the reviewer's.
        self::assertSame(LegalObligation::UNDER_REVIEW, $this->only()->compliance_status);
        self::assertSame(LegalObligation::IN_PROGRESS, $this->only()->lifecycle_state);

        // The applicability is a statement about law and facts, not about work, so it is still kept
        // current underneath them.
        self::assertSame('yes', $this->only()->applicability);
    }

    #[Test]
    public function an_unverified_activity_makes_the_obligation_unknown_and_records_it(): void
    {
        /*
         * R15.7, end to end. An owner has said in onboarding that the business imports cosmetics;
         * nobody has checked it against the licence. The rule that turns on that activity cannot
         * be answered — and the obligation is **recorded**, as `unknown`, naming what is missing.
         *
         * Recorded rather than declined, because a row that is not there is an obligation the
         * Control Tower does not count, which is §4's false clean bill reached by omission. And
         * `unknown` rather than `no`, because the entity may very well owe this: nobody has
         * established that it does not.
         */
        $this->activeFilingRule([
            'compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics'],
        ]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::ASSERTED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('unknown', $obligation->applicability);
        self::assertSame(LegalObligation::UNKNOWN, $obligation->compliance_status);
        self::assertNotSame(LegalObligation::NOT_APPLICABLE, $obligation->compliance_status);

        // The reason is machine-readable and names the fact that is missing, so the Control Tower
        // can send a reader to the person who can verify it rather than to onboarding.
        self::assertSame(
            ['activity' => 'recorded_but_not_verified'],
            $obligation->applicability_reason['gaps'] ?? null,
        );
    }

    #[Test]
    public function the_same_activity_once_verified_answers_the_rule(): void
    {
        // The other half, and the reason the first is not simply an obstacle: verification is a
        // gate, not a wall. The obligation that was unknown becomes owed once a person has checked
        // the activity, without the rule or the fact changing in any other way.
        $this->activeFilingRule([
            'compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics'],
        ]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('yes', $obligation->applicability);
        self::assertSame([], $obligation->applicability_reason['gaps'] ?? null);
    }

    #[Test]
    public function a_proposed_activity_leaves_the_obligation_unknown_for_a_different_reason(): void
    {
        // §7: a model's extraction is read by no engine. The obligation is still recorded and still
        // unknown, and the reason says nobody recorded the activity — because nobody did. A reader
        // told it was awaiting verification would go looking for a person who had recorded nothing.
        $this->activeFilingRule([
            'compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics'],
        ]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Guessed from a PDF', 'code' => 'cosmetics'],
            provenance: LegalFactKey::AI_PROPOSED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('unknown', $obligation->applicability);
        self::assertSame(
            ['activity' => 'nobody_recorded_it'],
            $obligation->applicability_reason['gaps'] ?? null,
        );
    }

    // --------------------------------------- §15: one filing, several activities asking for it

    #[Test]
    public function two_activities_requiring_the_same_return_produce_one_obligation(): void
    {
        /*
         * R15.9's acceptance, and the owner's own closing sentence in §15: "دعم أكثر من نشاط
         * للشركة الواحدة، ودمج الالتزامات الناتجة عنها دون تكرار".
         *
         * A trading-and-cosmetics business files one monthly VAT return. Before the declared
         * identity, the pack's general VAT rule and its cosmetics-sector rule produced two rows for
         * the same return, both due on the same day, both counted by the Control Tower, and filing
         * one left the other overdue for ever.
         */
        $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => [
                    'key' => 'vat.return.cosmetics',
                    'obligation_identity' => 'vat.return',
                    'title' => 'Quarterly return, cosmetics',
                ],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(2, $summary['considered'], 'both rules were read');
        self::assertSame(1, $this->obligations()->count(), 'and they produced one filing, not two');

        $obligation = $this->only();

        self::assertSame('value_added_tax:vat.return', $obligation->obligation_key);
        self::assertSame('yes', $obligation->applicability);

        // R15.9: "the merged obligation records every contributing activity". The general rule
        // reads no activity and contributes none; the cosmetics rule contributes its own.
        $contributions = $obligation->contributions()->get();

        self::assertCount(2, $contributions);
        self::assertSame(['cosmetics'], ObligationMerge::activities($contributions));
        self::assertSame(
            ['', 'cosmetics'],
            $contributions->pluck('activity_code')->sort()->values()->all(),
        );
    }

    #[Test]
    public function a_merged_obligation_names_every_rule_that_asked_for_it(): void
    {
        // R15.10: provenance "exposed on the obligation rather than collapsed into one
        // unattributed row". Each line carries its own rule, its own version, and what that
        // version answered by itself — which is how a reader tells a filing two laws agree on from
        // one resting on a single leg.
        [$general, $cosmetics] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => ['key' => 'vat.return.cosmetics', 'obligation_identity' => 'vat.return'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $versions = $this->only()->contributions()->pluck('legal_rule_version_id')->sort()->values()->all();

        self::assertSame(
            collect([$general->id, $cosmetics->id])->sort()->values()->all(),
            $versions,
            'both versions are cited, at the version each answered under',
        );

        foreach ($this->only()->contributions()->get() as $line) {
            self::assertSame('yes', $line->applicability, 'each rule answered for itself');
            self::assertIsArray($line->applicability_reason);
            self::assertArrayHasKey('trace', $line->applicability_reason);
        }
    }

    #[Test]
    public function the_obligation_stands_on_the_remaining_rule_when_an_activity_goes(): void
    {
        /*
         * R15.10's second half: "a test removes one of the two activities and asserts the
         * obligation stands on the remaining rule with that rule's provenance rather than being
         * deleted."
         *
         * Nothing here deletes. The cosmetics rule still runs — it is still an approved rule in
         * this jurisdiction — and now answers `no`, because the activity it reads is gone. Its line
         * says so, the general rule's line still says yes, and §15's merge means the filing is
         * still owed. §9 requires an obligation's status to be reproducible, which a deletion makes
         * impossible.
         */
        [$general] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => ['key' => 'vat.return.cosmetics', 'obligation_identity' => 'vat.return'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $activity = $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        self::assertSame(1, $this->obligations()->count());

        // The activity stops being in force, the way the directory closes a fact.
        LegalEntityFact::query()->withoutLegalEntityScope()->whereKey($activity->id)->update([
            'effective_to' => '2026-06-30',
        ]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame(1, $this->obligations()->count(), 'nothing was deleted and nothing duplicated');
        self::assertSame('yes', $obligation->applicability, 'the general rule still requires it');
        self::assertSame(
            $general->id,
            $obligation->determined_rule_version_id,
            'and the row cites the rule whose answer that is',
        );

        $byRule = $obligation->contributions()->get()->keyBy('legal_rule_version_id');

        self::assertSame('yes', $byRule[$general->id]->applicability);
        self::assertCount(2, $byRule, 'the cosmetics rule keeps its line, saying what it now answers');
    }

    #[Test]
    public function a_rule_that_could_not_be_evaluated_does_not_turn_a_merged_filing_off(): void
    {
        /*
         * The merge order, which is §9's rule restated: "no implicit conversion of unknown to not
         * applicable". One rule cannot be evaluated and the other says the law does not reach this
         * entity. `no` would be a conclusion reached by arithmetic — the corrupted rule has
         * established nothing, and combining nothing with a `no` is not a `no`.
         */
        [$broken] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => ['key' => 'vat.return.cosmetics', 'obligation_identity' => 'vat.return'],
            ],
        ]);

        // Employee count high enough for the general rule, and an activity that is not cosmetics,
        // so the cosmetics rule answers a clean `no` on its own.
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'General trading', 'code' => 'trading'],
            provenance: LegalFactKey::VERIFIED,
        );

        $this->corrupt($broken, ['compare' => ['input' => 'nobody_declared_this', 'op' => '>=', 'value' => 1]]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('unknown', $obligation->applicability);
        self::assertSame(LegalObligation::UNKNOWN, $obligation->compliance_status);
        self::assertNotSame(LegalObligation::NOT_APPLICABLE, $obligation->compliance_status);

        $answers = $obligation->contributions()->pluck('applicability')->sort()->values()->all();

        self::assertSame(['no', 'unknown'], $answers, 'each rule kept its own answer');
    }

    #[Test]
    public function a_wall_of_no_is_the_one_shape_that_is_not_applicable(): void
    {
        // The other end of the order. Every rule that could speak said the law does not reach this
        // entity for this period, and none of them was unable to tell — the one shape that honestly
        // supports `not_applicable`.
        $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 500]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => ['key' => 'vat.return.cosmetics', 'obligation_identity' => 'vat.return'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'General trading', 'code' => 'trading'],
            provenance: LegalFactKey::VERIFIED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('no', $obligation->applicability);
        self::assertSame(LegalObligation::NOT_APPLICABLE, $obligation->compliance_status);
        self::assertSame(['no', 'no'], $obligation->contributions()->pluck('applicability')->all());
    }

    #[Test]
    public function a_rule_that_declares_no_identity_is_still_its_own_obligation(): void
    {
        // Nothing already recorded changes key. A rule that declares no identity is its own, which
        // is what every rule meant before §15's merge existed — so two such rules in one pack are
        // still two filings, and must be.
        $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.ledger'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(
            ['value_added_tax:vat.ledger', 'value_added_tax:vat.return'],
            $this->obligations()->pluck('obligation_key')->sort()->values()->all(),
        );
    }

    #[Test]
    public function re_running_a_merged_obligation_writes_nothing(): void
    {
        // Idempotence, with the merge in the way. Two rules, two lines, and a second scan that
        // reports `unchanged` — the thing a nightly job has to be able to do for ever.
        $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => ['key' => 'vat.return.cosmetics', 'obligation_identity' => 'vat.return'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        $second = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $second['recorded']);
        self::assertSame(0, $second['refreshed']);
        self::assertSame(2, $second['unchanged'], 'both rules reported no change');
        self::assertSame(2, $this->only()->contributions()->count(), 'and no line was added again');
    }

    #[Test]
    public function a_filed_merged_obligation_keeps_the_provenance_it_was_filed_on(): void
    {
        /*
         * §9 preserves an obligation filed under a historical version. Refreshing a line on a filed
         * row would change what the filing rests on, which is the same rewriting of history by
         * another door — so the lines are frozen with the row, and the run reports the skip by name
         * rather than applying the change quietly.
         *
         * Both rules exist from the start, because a published pack version is frozen and a curator
         * cannot add a rule to one. What arrives late is the *fact*: the cosmetics activity is
         * verified only after the return has been filed, so the cosmetics rule would move from
         * `unknown` to `yes` on the next scan.
         */
        $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => ['key' => 'vat.return.cosmetics', 'obligation_identity' => 'vat.return'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $filed = $this->only();

        self::assertSame(
            ['unknown', 'yes'],
            $filed->contributions()->pluck('applicability')->sort()->values()->all(),
            'the cosmetics rule could not answer while no activity was recorded at all',
        );

        $this->obligations()->whereKey($filed->id)->update(['lifecycle_state' => LegalObligation::SUBMITTED]);

        // The activity is verified afterwards. On an unfiled obligation this would move the
        // cosmetics line to `yes`.
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(2, $summary['left_as_filed'], 'both rules were refused by the filed row');
        self::assertSame(
            ['already_filed:'.LegalObligation::SUBMITTED, 'already_filed:'.LegalObligation::SUBMITTED],
            array_column($summary['declined'], 'reason'),
        );

        $after = $this->only();

        self::assertSame(2, $after->contributions()->count(), 'no line was added');
        self::assertSame(
            ['unknown', 'yes'],
            $after->contributions()->pluck('applicability')->sort()->values()->all(),
            'and no line was rewritten: the filing still rests on exactly what it was filed on',
        );
    }

    // ------------------------------------------ §15: an exemption is a record, not a deletion

    #[Test]
    public function an_approved_exemption_leaves_the_obligation_on_record_and_says_why(): void
    {
        /*
         * R15.11's acceptance: "activity A's rule requires a filing and activity B's approved
         * exemption removes it shows the obligation present with an `exempt` applicability and a
         * linked exception record naming the exempting rule version and its effective period; no
         * code path deletes the obligation row."
         *
         * The deletion is the thing being ruled out. Not writing the obligation at all would make
         * every screen right about what is owed and unable to say why, and a reader asking "do we
         * file a VAT return?" would get silence rather than "no, and here is the rule".
         */
        [, $exemption] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => [
                    'key' => 'vat.return.exempt',
                    'kind' => RuleOutcome::EXEMPTION,
                    'obligation_identity' => 'vat.return',
                    'title' => 'Cosmetics importers do not file',
                ],
                'outcome' => ['scope' => 'Cosmetics importers in the free zone', 'full' => true],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(1, $summary['exempted']);
        self::assertSame(1, $this->obligations()->count(), 'the obligation is on record, not deleted');

        $obligation = $this->only();

        self::assertSame('exempt', $obligation->applicability);
        self::assertSame(LegalObligation::NOT_APPLICABLE, $obligation->compliance_status);

        // `exempt` and not `no`: the law does reach this entity and then lets it go, which is a
        // thing an auditor asks about and a thing that stops being true when the exemption lapses.
        self::assertNotSame('no', $obligation->applicability);

        $exception = $obligation->exceptions()->first();

        self::assertNotNull($exception);
        self::assertSame((int) $exemption->id, (int) $exception->legal_rule_version_id);
        self::assertSame('Cosmetics importers in the free zone', $exception->scope);
        self::assertTrue($exception->is_full);
        self::assertSame('2026-01-01', $exception->effective_from?->toDateString());
        self::assertSame('cosmetics', $exception->activity_code);

        // And the duty rule's own line is still there, still saying the filing is required. The
        // obligation is exempt from something, which is not the same as never having been owed.
        self::assertSame(['yes'], $obligation->contributions()->pluck('applicability')->all());
    }

    #[Test]
    public function a_later_scan_does_not_quietly_un_exempt_the_obligation(): void
    {
        // The defect this would have had. The duty rule still says the filing is required and on the
        // next nightly scan says so again, so an exemption applied only where it is written would
        // last exactly until the next run.
        $this->exemptedReturn();

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        self::assertSame('exempt', $this->only()->applicability);

        $second = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame('exempt', $this->only()->applicability);
        self::assertSame(0, $second['refreshed'], 'and the second scan wrote nothing at all');
    }

    #[Test]
    public function a_partial_exemption_still_leaves_a_return_to_file(): void
    {
        /*
         * The one mistake this table exists to make impossible. An exemption that lowers a rate is
         * worth recording and does not remove the duty — a reader should know it is there, and
         * `is_full = false` must never suppress a filing.
         */
        $this->exemptedReturn(outcome: [
            'scope' => 'Reduced rate for cosmetics',
            'full' => false,
            'rate' => '0.02',
            'unit' => 'percent',
        ]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        self::assertSame('yes', $obligation->applicability, 'the return is still owed');
        self::assertSame(LegalObligation::PENDING, $obligation->compliance_status);

        $exception = $obligation->exceptions()->first();

        self::assertNotNull($exception, 'and the partial exemption is on record all the same');
        self::assertFalse($exception->is_full);
    }

    #[Test]
    public function an_exemption_that_could_not_be_evaluated_is_not_a_permission_not_to_file(): void
    {
        // A corrupted exemption records nothing and is reported. Applying it would be inventing a
        // permission not to file out of a rule nobody can read; ignoring it silently would leave
        // the obligation looking simply owed with no sign that something went wrong.
        $exemption = $this->exemptedReturn();

        $this->corrupt($exemption, ['compare' => ['input' => 'nobody_declared_this', 'op' => '=', 'value' => 'x']]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $summary['exempted']);
        self::assertSame('yes', $this->only()->applicability);
        self::assertSame(0, $this->only()->exceptions()->count());
        self::assertSame(
            [RuleVerdict::COULD_NOT_BE_EVALUATED],
            array_column($summary['incomplete'], 'reason'),
        );
    }

    #[Test]
    public function an_exemption_the_entity_does_not_meet_records_nothing(): void
    {
        // Most entities are not exempt from most things. An exemption that answered `no` has said
        // so rather than failed, and nothing is written or reported.
        $this->exemptedReturn(activityCode: 'trading');

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $summary['exempted']);
        self::assertSame([], $summary['declined']);
        self::assertSame('yes', $this->only()->applicability);
        self::assertSame(0, $this->only()->exceptions()->count());
    }

    #[Test]
    public function an_exemption_naming_an_obligation_nothing_produces_is_declined_by_name(): void
    {
        // A curator's typo, reported rather than invented. Writing the obligation so that there is
        // something to exempt would put a duty on screen that no rule asked for.
        $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => [
                    'key' => 'vat.return.exempt',
                    'kind' => RuleOutcome::EXEMPTION,
                    'obligation_identity' => 'vat.retrun',
                ],
                'outcome' => ['scope' => 'Cosmetics importers', 'full' => true],
            ],
        ]);

        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $this->obligations()->count());
        self::assertSame(
            ['no_obligation_answers_to:value_added_tax:vat.retrun'],
            array_column($summary['declined'], 'reason'),
        );
    }

    #[Test]
    public function an_exemption_naming_no_obligation_at_all_is_declined(): void
    {
        // An exemption rule that declares no identity exempts nothing in particular, which is what
        // every exemption rule did before §15's merge existed. Said out loud rather than skipped.
        $this->activeFilingRules([
            [
                'expression' => ['always' => true],
                'ruleOverrides' => ['key' => 'vat.rate.exempt', 'kind' => RuleOutcome::EXEMPTION],
                'outcome' => ['scope' => 'Something M4 reads', 'full' => true],
            ],
        ]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(
            ['the_exemption_names_no_obligation'],
            array_column($summary['declined'], 'reason'),
        );
    }

    #[Test]
    public function a_filed_return_is_not_unfiled_by_an_exemption(): void
    {
        /*
         * A return that has been filed was owed when it was filed. §9's preserved history, from the
         * other direction: rewriting the row would say the filing had never been due, and a reader
         * would be looking at a submitted return against an obligation that reads as exempt.
         *
         * Both rules exist from the start, because a published pack version is frozen. What arrives
         * late is the fact — the entity traded, filed its return, and only afterwards was its
         * cosmetics activity verified.
         */
        $this->exemptedReturn(activityCode: 'trading');

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $filed = $this->only();

        self::assertSame('yes', $filed->applicability, 'the exemption did not apply to a trader');

        $this->obligations()->whereKey($filed->id)->update(['lifecycle_state' => LegalObligation::SUBMITTED]);

        /*
         * The trading activity is closed as the cosmetics one opens, rather than both standing at
         * once. With two in force the rule reads `the_entity_has_several_and_the_rule_reads_one` and
         * the exemption answers `unknown`, which would make this case pass without the exemption
         * ever having been refused — the negative check for it found exactly that.
         */
        LegalEntityFact::query()->withoutLegalEntityScope()
            ->where('fact_key', LegalFactKey::ACTUAL_ACTIVITY)
            ->update(['effective_to' => '2026-06-30']);

        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            from: '2026-07-01',
            provenance: LegalFactKey::VERIFIED,
        );

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame('yes', $this->only()->applicability, 'the filed return still reads as owed');
        self::assertSame(0, $this->only()->exceptions()->count(), 'and took no exemption on record');

        // Twice: once for the duty rule's refresh and once for the exemption, both refused by the
        // filed row. The exemption really did reach it rather than gapping out on the way.
        self::assertSame(
            ['already_filed:'.LegalObligation::SUBMITTED, 'already_filed:'.LegalObligation::SUBMITTED],
            array_column($summary['declined'], 'reason'),
        );
    }

    #[Test]
    public function nothing_the_engine_derives_is_ever_called_compliant(): void
    {
        $this->activeFilingRule(['always' => true]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // §9: "pending approval is not proof of fulfillment". A machine that read the law and found
        // it applies has established that something is owed, never that it was done.
        self::assertSame(
            0,
            $this->obligations()->where('compliance_status', LegalObligation::COMPLIANT)->count(),
        );
        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status);
    }

    #[Test]
    public function compliant_without_evidence_is_refused_by_the_database(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        // Not merely discouraged in the service layer: a CHECK cannot count rows in another table, so
        // a trigger does. Anything that writes this row — a controller, a fixture, a migration, a
        // hand-typed update — meets the same refusal.
        $refused = $this->refused(fn () => $this->obligations()
            ->whereKey($obligation->id)
            ->update(['compliance_status' => LegalObligation::COMPLIANT]));

        self::assertNotNull($refused, 'an obligation was called compliant with no evidence behind it');
        self::assertStringContainsString('evidence', mb_strtolower($refused));
    }

    #[Test]
    public function evidence_is_what_makes_compliant_possible_at_all(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        [$evidence, $problems] = app(ObligationRegistry::class)->recordEvidence($obligation, [
            'kind' => LegalObligationEvidence::FILING_RECEIPT,
            'reference' => 'FTA-2026-Q4-884213',
            'occurred_on' => '2027-01-20',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalObligationEvidence::class, $evidence);
        self::assertTrue($evidence->isIndependent());

        // The entity is copied from the obligation, never taken from the caller: the composite
        // foreign key means a mismatched pair is refused, and copying means one entity's receipt
        // cannot be filed against another's obligation even by accident.
        self::assertSame((int) $obligation->legal_entity_id, (int) $evidence->legal_entity_id);

        $this->obligations()->whereKey($obligation->id)->update([
            'compliance_status' => LegalObligation::COMPLIANT,
            'lifecycle_state' => LegalObligation::ACCEPTED,
        ]);

        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);
    }

    #[Test]
    public function evidence_that_claims_to_cite_a_source_must_actually_cite_one(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        [$nothing, $problems] = app(ObligationRegistry::class)->recordEvidence($this->only(), [
            'kind' => LegalObligationEvidence::SOURCE_VERSION,
            'reference' => 'Article 19(1)',
        ], $this->curator());

        self::assertNull($nothing);
        self::assertSame(['source_evidence_cites_no_version'], $problems);

        [$blank, $blankProblems] = app(ObligationRegistry::class)->recordEvidence($this->only(), [
            'kind' => LegalObligationEvidence::DOCUMENT,
            'reference' => '   ',
        ], $this->curator());

        self::assertNull($blank);
        self::assertSame(['reference_is_blank'], $blankProblems);
    }

    #[Test]
    public function closing_an_obligation_requires_a_reason_and_says_nothing_about_compliance(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $registry = app(ObligationRegistry::class);

        [$nothing, $problems] = $registry->close($this->only(), '   ');

        self::assertNull($nothing);
        self::assertSame(['closure_states_no_reason'], $problems);
        self::assertSame(LegalObligation::DRAFT, $this->only()->lifecycle_state);

        [$closed, $closeProblems] = $registry->close(
            $this->only(),
            'The authority confirmed in writing that no return is due for this period.',
            $this->curator(),
        );

        self::assertSame([], $closeProblems);
        self::assertInstanceOf(LegalObligation::class, $closed);
        self::assertSame(LegalObligation::CLOSED, $closed->lifecycle_state);
        self::assertStringContainsString('no return is due', (string) $closed->closure_reason);

        // Closed is not discharged. The status is exactly what it was, because "we stopped tracking
        // this" says nothing about whether the duty was performed — and writing `compliant` here
        // would be the unevidenced clean bill §9 forbids.
        self::assertSame(LegalObligation::PENDING, $closed->compliance_status);

        [, $again] = $registry->close($this->only(), 'a second reason');
        self::assertSame(['already_closed'], $again);
    }

    #[Test]
    public function a_closed_obligation_is_not_reopened_by_the_next_scheduled_run(): void
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        app(ObligationRegistry::class)->close($this->only(), 'Superseded by a group filing.');

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(1, $summary['left_as_filed']);
        self::assertSame(LegalObligation::CLOSED, $this->only()->lifecycle_state);
        self::assertStringContainsString('group filing', (string) $this->only()->closure_reason);
    }

    #[Test]
    public function a_synthetic_pack_puts_nobody_under_a_duty(): void
    {
        $this->activeFilingRule(
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
            packOverrides: ['test_only' => true, 'code' => 'AE.vat.synthetic'],
        );
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // A pack marked `test_only` has no official source behind it. An obligation derived from one
        // would be §1's fabricated obligation, and nobody would have fabricated it on purpose.
        self::assertSame(0, $summary['considered']);
        self::assertSame(0, $this->obligations()->count());
    }

    #[Test]
    public function a_rule_that_describes_the_law_rather_than_a_duty_creates_no_obligation(): void
    {
        $this->activeFilingRule(
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
            ruleOverrides: ['kind' => RuleOutcome::RATE, 'key' => 'vat.standard_rate'],
            outcome: ['rate' => '5', 'unit' => 'percent', 'applies_per' => 'per_transaction'],
        );
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // A rate is not something an entity can be compliant or non-compliant with. Of the eight rule
        // kinds only three describe an act somebody must perform.
        self::assertSame(0, $summary['considered']);
        self::assertSame(0, $this->obligations()->count());
        self::assertSame(
            [RuleOutcome::FILING_REQUIREMENT, RuleOutcome::RECORD_KEEPING, RuleOutcome::REGISTRATION_THRESHOLD],
            ObligationEngine::OBLIGATION_KINDS,
        );
    }

    #[Test]
    public function a_registration_threshold_is_owed_once_rather_than_once_a_quarter(): void
    {
        $this->activeFilingRule(
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
            ruleOverrides: ['kind' => RuleOutcome::REGISTRATION_THRESHOLD, 'key' => 'vat.registration'],
            outcome: ['amount' => '375000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months'],
        );
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        // You register once, not once per measurement window. The recurrence records which kind of
        // threshold it was; the period says there is no window to file for.
        self::assertSame(ObligationPeriod::ONCE, $obligation->period_key);
        self::assertSame('rolling_threshold', $obligation->recurrence);
        self::assertNull($obligation->period_start);
        self::assertNull($obligation->period_end);
    }

    #[Test]
    public function a_fiscal_year_follows_the_entitys_own_year_and_is_declined_without_one(): void
    {
        $this->activeFilingRule(
            ['always' => true],
            outcome: ['form' => 'CT-100', 'frequency' => 'fiscal_year'],
            ruleOverrides: ['key' => 'ct.return'],
        );

        // Nobody has recorded when this entity's year begins. Assuming January would invent the date
        // the obligation starts, which §1 forbids, and a deadline would hang off the invention.
        $declined = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $this->obligations()->count());
        self::assertSame(['no_period_could_be_placed'], array_column($declined['declined'], 'reason'));

        $this->fact(LegalFactKey::FISCAL_PERIOD, ['start_month' => 4, 'start_day' => 1]);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $obligation = $this->only();

        // 20 December 2026 falls in the year that opened on 1 April 2026.
        self::assertSame('FY2026', $obligation->period_key);
        self::assertSame('2026-04-01', $obligation->period_start?->toDateString());
        self::assertSame('2027-03-31', $obligation->period_end?->toDateString());
        self::assertSame('annual', $obligation->recurrence);
    }

    #[Test]
    public function an_establishment_closed_before_the_date_brings_no_obligations(): void
    {
        $emirate = $this->subJurisdiction();
        $this->activeFilingRule(
            ['always' => true],
            packOverrides: ['jurisdiction_id' => $emirate->id, 'code' => 'AE.DXB.licensing', 'topic' => 'licensing'],
            ruleOverrides: ['key' => 'licence.renewal'],
        );

        LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id,
            'kind' => 'branch',
            'name' => 'Closed branch',
            'jurisdiction_id' => $emirate->id,
            'opened_on' => '2024-01-01',
            'closed_on' => '2025-06-30',
        ]);

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // §9's dates decide, not the row's presence. A branch closed last year does not create this
        // year's obligations, and its historical ones are preserved by not being touched.
        self::assertNotContains((int) $emirate->id, $summary['jurisdiction_ids']);
        self::assertSame(0, $this->obligations()->count());
    }

    #[Test]
    public function an_entity_established_in_a_sub_jurisdiction_answers_to_the_country_above_it(): void
    {
        $emirate = $this->subJurisdiction();

        // The pack is the country's; the establishment is the emirate's.
        $this->activeFilingRule(['always' => true]);

        LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id,
            'kind' => 'branch',
            'name' => 'Open branch',
            'jurisdiction_id' => $emirate->id,
            'opened_on' => '2024-01-01',
        ]);

        // The entity itself names no jurisdiction, so the only route to the country's law is up
        // through the emirate's lineage.
        $this->obligations();
        LegalEntity::query()->withoutLegalEntityScope()->whereKey($this->entity()->id)
            ->update(['jurisdiction_id' => null]);

        $summary = $this->engine()->evaluateEntity($this->entity()->fresh() ?? $this->entity(), $this->asOf());

        self::assertContains((int) $this->jurisdiction()->id, $summary['jurisdiction_ids']);
        self::assertSame(1, $this->obligations()->count());
    }

    #[Test]
    public function two_entities_do_not_share_one_obligation(): void
    {
        $this->activeFilingRule(['always' => true]);

        $other = $this->secondEntity();

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        $this->engine()->evaluateEntity($other, $this->asOf());

        // The deduplication key opens with the legal entity, so the same rule and period for two
        // entities is two obligations. A key that began with the rule would have made the second
        // entity's duty overwrite the first's.
        self::assertSame(2, LegalObligation::query()->withoutLegalEntityScope()->count());

        $expected = [(int) $this->entity()->id, (int) $other->id];
        sort($expected);

        self::assertSame(
            $expected,
            LegalObligation::query()->withoutLegalEntityScope()
                ->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all(),
        );
    }

    #[Test]
    public function the_identity_index_refuses_a_second_row_for_the_same_duty(): void
    {
        $this->activeFilingRule(['always' => true]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $existing = $this->only();

        // The guarantee underneath idempotency. Were it only the service layer's check, two scans
        // racing would each find nothing and each insert.
        $refused = $this->refused(fn () => LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $existing->legal_entity_id,
            'jurisdiction_id' => $existing->jurisdiction_id,
            'obligation_key' => $existing->obligation_key,
            'period_key' => $existing->period_key,
            'trigger_key' => $existing->trigger_key,
            'topic' => $existing->topic,
            'recurrence' => $existing->recurrence,
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'a duplicate, deliberately',
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]));

        self::assertNotNull($refused, 'a duplicate obligation was accepted');
        self::assertStringContainsString('legal_obligations_identity_unique', $refused);
    }

    #[Test]
    public function the_period_keys_are_what_a_person_would_recognise(): void
    {
        $asOf = CarbonImmutable::parse('2026-12-20');
        $entity = $this->entity();

        $cases = [
            'day' => ['2026-12-20', '2026-12-20', '2026-12-20'],
            'month' => ['2026-12', '2026-12-01', '2026-12-31'],
            'quarter' => ['2026-Q4', '2026-10-01', '2026-12-31'],
            'half_year' => ['2026-H2', '2026-07-01', '2026-12-31'],
            'year' => ['2026', '2026-01-01', '2026-12-31'],
            'calendar_year' => ['2026', '2026-01-01', '2026-12-31'],
        ];

        foreach ($cases as $frequency => [$key, $start, $end]) {
            $period = ObligationPeriod::containing($frequency, $asOf, $entity);

            self::assertNotNull($period, $frequency.' placed no period around a date inside it');
            self::assertSame($key, $period->key, $frequency);
            self::assertSame($start, $period->start?->toDateString(), $frequency);
            self::assertSame($end, $period->end?->toDateString(), $frequency);
        }

        foreach (['rolling_12_months', 'since_inception', 'per_transaction'] as $measurement) {
            $period = ObligationPeriod::containing($measurement, $asOf, $entity);

            self::assertNotNull($period, $measurement);
            self::assertSame(ObligationPeriod::ONCE, $period->key, $measurement);
        }

        // A frequency this platform cannot place is declined rather than guessed at.
        self::assertNull(ObligationPeriod::containing('fortnightly', $asOf, $entity));
    }

    #[Test]
    public function every_recurrence_this_engine_can_produce_is_one_the_column_accepts(): void
    {
        // The two vocabularies are deliberately different, so they can drift. A mismatch would
        // surface as a database error on a nightly run rather than as a failing test — which is
        // exactly the sort of failure nobody sees until an owner does.
        foreach (array_merge(RuleOutcome::PERIODS, ['fortnightly', '']) as $frequency) {
            $recurrence = ObligationPeriod::recurrenceFor($frequency);

            self::assertTrue(
                ObligationPeriod::recurrenceIsKnown($recurrence),
                'frequency `'.$frequency.'` maps to `'.$recurrence.'`, which `legal_obligations` refuses',
            );
        }
    }

    #[Test]
    public function a_rule_version_not_yet_in_force_decides_nothing(): void
    {
        // Activated, but speaking from next year. Activation says the curators stand behind it; the
        // dates say when it applies, and a version that takes effect later says nothing about now.
        // Set at creation, not by amending it afterwards: `premier_rule_version_is_immutable` refuses
        // to let an active version's content change, which is exactly what freezing one is for.
        $version = $this->activeFilingRule(['always' => true], effectiveFrom: '2027-06-01');

        self::assertSame(LegalRuleVersion::ACTIVE, $version->status);
        self::assertSame('2027-06-01', $version->effective_from?->toDateString());

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $summary['considered']);
        self::assertSame(0, $this->obligations()->count());
    }

    #[Test]
    public function the_scan_queues_one_job_for_each_entity_the_law_applies_to(): void
    {
        Queue::fake();

        $this->entity();
        $planned = $this->plannedEntity();

        $this->artisan('premier:evaluate-obligations')
            ->expectsOutputToContain('1 legal entities queued.')
            ->assertExitCode(0);

        Queue::assertPushed(
            EvaluateLegalObligations::class,
            fn (EvaluateLegalObligations $job): bool => $job->legalEntityId === (int) $this->entity()->id,
        );

        // §9's obligations are owed by legal persons. A planned entity is a company nobody has formed,
        // and an obligation against one would sit in §4's denominator making the estate look worse
        // than it is.
        Queue::assertNotPushed(
            EvaluateLegalObligations::class,
            fn (EvaluateLegalObligations $job): bool => $job->legalEntityId === (int) $planned->id,
        );
    }

    #[Test]
    public function a_dry_run_lists_the_entities_and_queues_nothing(): void
    {
        Queue::fake();

        $entity = $this->entity();

        $this->artisan('premier:evaluate-obligations --dry-run')
            ->expectsOutputToContain((string) $entity->id)
            ->expectsOutputToContain('would be evaluated')
            ->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    #[Test]
    public function naming_an_entity_that_cannot_be_evaluated_fails_rather_than_reporting_success(): void
    {
        Queue::fake();

        $this->artisan('premier:evaluate-obligations --entity=999999')->assertExitCode(1);
        $this->artisan('premier:evaluate-obligations --entity='.$this->plannedEntity()->id)->assertExitCode(1);

        // The failure mode this guards is a cron wrapper reading exit 0 and a log line saying nothing
        // happened, which together look exactly like a healthy run with nothing to do.
        Queue::assertNothingPushed();
    }

    #[Test]
    public function the_job_evaluates_the_entity_it_was_given_and_nothing_else(): void
    {
        $this->activeFilingRule(['always' => true]);

        $entity = $this->entity();
        $other = $this->secondEntity();

        (new EvaluateLegalObligations((int) $entity->id, '2026-12-20'))
            ->handle(app(ObligationEngine::class), app(LegalEntityContext::class));

        self::assertSame(1, LegalObligation::query()->withoutLegalEntityScope()->count());
        self::assertSame(
            (int) $entity->id,
            (int) LegalObligation::query()->withoutLegalEntityScope()->value('legal_entity_id'),
        );
        self::assertSame(
            0,
            LegalObligation::query()->withoutLegalEntityScope()
                ->where('legal_entity_id', $other->id)->count(),
        );
    }

    #[Test]
    public function the_job_refuses_a_planned_entity_even_when_something_queued_one(): void
    {
        $this->activeFilingRule(['always' => true]);

        $planned = $this->plannedEntity();

        // The command filters these out, so this can only happen two ways — somebody dispatches the
        // job directly, or an entity was registered when the job was queued and planned by the time
        // it ran. Both are ordinary, and the guard belongs in the job because the job is what writes.
        (new EvaluateLegalObligations((int) $planned->id))
            ->handle(app(ObligationEngine::class), app(LegalEntityContext::class));

        self::assertSame(
            0,
            LegalObligation::query()->withoutLegalEntityScope()
                ->where('legal_entity_id', $planned->id)->count(),
            'an obligation was recorded against a company nobody has formed',
        );
    }

    #[Test]
    public function the_job_leaves_the_scope_as_it_found_it(): void
    {
        $this->activeFilingRule(['always' => true]);

        $entity = $this->entity();
        $context = app(LegalEntityContext::class);

        self::assertFalse($context->isUnscoped(), 'the scope was already lifted before the job ran');

        (new EvaluateLegalObligations((int) $entity->id))
            ->handle(app(ObligationEngine::class), $context);

        // `runUnscoped` restores the previous state in a `finally`, and this is the assertion that
        // says so: a job that left the scope lifted would hand the next request in the same worker
        // every entity in the estate.
        self::assertFalse($context->isUnscoped(), 'the job left the legal-entity scope lifted');
    }

    #[Test]
    public function the_job_is_unique_per_entity_and_date(): void
    {
        $today = new EvaluateLegalObligations(7);
        $same = new EvaluateLegalObligations(7);
        $other = new EvaluateLegalObligations(8);
        $dated = new EvaluateLegalObligations(7, '2026-09-30');

        self::assertSame($today->uniqueId(), $same->uniqueId());
        self::assertNotSame($today->uniqueId(), $other->uniqueId());

        // A back-dated run for a past period is not the same work as today's, so it must not be
        // dropped as a duplicate of it.
        self::assertNotSame($today->uniqueId(), $dated->uniqueId());

        // The lock has to expire before the next scheduled run, or that run is silently skipped —
        // and a dropped unique lock looks exactly like a job that was never queued.
        self::assertLessThan(86400, $today->uniqueFor());
    }

    #[Test]
    public function the_schedule_runs_the_evaluation_daily(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            static fn ($event): bool => str_contains((string) $event->command, 'premier:evaluate-obligations'),
        ));

        self::assertCount(1, $events, 'the obligation evaluation is not scheduled exactly once');
        self::assertSame('20 3 * * *', $events[0]->expression);

        // One server, because the scan is the thing that decides which entities to queue, and two
        // servers deciding that at once is two jobs per entity competing for the same unique lock.
        self::assertTrue($events[0]->onOneServer);
    }

    // ---------------------------------------------------------------- fixtures

    private function engine(): ObligationEngine
    {
        return app(ObligationEngine::class);
    }

    private function asOf(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-20');
    }

    /** @return Builder<LegalObligation> */
    private function obligations(): Builder
    {
        return LegalObligation::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $this->entity()->id);
    }

    private function only(): LegalObligation
    {
        $obligations = $this->obligations()->get();

        self::assertCount(1, $obligations, 'expected exactly one obligation for this entity');

        /** @var LegalObligation $obligation */
        $obligation = $obligations->first();

        return $obligation;
    }

    /**
     * The database's refusal of a statement, as a message, or null if it was accepted.
     *
     * Each attempt is wrapped in a savepoint. PostgreSQL aborts the whole transaction at the first
     * refused statement, and `RefreshDatabase` has one open, so without this the next query in the
     * test fails with `25P02` instead of running.
     */
    private function refused(callable $attempt): ?string
    {
        DB::beginTransaction();

        try {
            $attempt();
            DB::rollBack();

            return null;
        } catch (\Throwable $e) {
            DB::rollBack();

            return $e->getMessage();
        }
    }

    /** @param  array<string, mixed>  $value */
    private function fact(
        string $key,
        array $value,
        string $from = '2026-01-01',
        string $provenance = LegalFactKey::OBSERVED,
    ): LegalEntityFact {
        $entity = $this->entity();

        // `legal_entity_facts_verified_is_attributed` refuses a verified fact that names nobody:
        // "somebody checked this" with no somebody is the claim §7's provenance exists to stop.
        $attribution = $provenance === LegalFactKey::VERIFIED
            ? ['verified_by' => $this->curator()->id, 'verified_at' => now()]
            : [];

        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => $provenance,
            'effective_from' => $from,
            'recorded_at' => now(),
            ...$attribution,
        ]);

        return $fact;
    }

    /**
     * The inputs an expression needs declared, by the names these tests use.
     *
     * `RuleInputs` refuses an input the expression never references and `recordVersion` refuses an
     * expression that reads an input nothing declares, so the two have to agree. Derived from the
     * expression rather than passed in, because a test that had to restate its own inputs would
     * eventually restate them wrongly and fail for a reason that had nothing to do with its point.
     *
     * @param  array<string, mixed>  $expression
     * @return array<string, array<string, mixed>>
     */
    private static function inputsFor(array $expression): array
    {
        $json = json_encode($expression) ?: '';

        $known = [
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
            // §15's activity question. Read through `code` rather than `label`, the same field the
            // registry's own keys use: comparing a free-text label is the assumed classification
            // §7 forbids.
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
            ],
        ];

        return array_filter(
            $known,
            static fn (string $name): bool => str_contains($json, '"'.$name.'"'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * A rule whose version is active, in a pack whose version is published, in a jurisdiction.
     *
     * The whole chain, because nothing shorter produces a rule the engine will read: a version is
     * only active once a person approved it and it cites an accepted text, and a pack version is only
     * active once it has been published the same way.
     *
     * The expression decides the inputs: one that reads `staff` declares the headcount fact, and
     * `['always' => true]` declares none, because {@see RuleInputs} refuses an input the expression
     * never references.
     *
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>|null  $outcome
     * @param  array<string, mixed>  $packOverrides
     * @param  array<string, mixed>  $ruleOverrides
     */
    private function activeFilingRule(
        array $expression,
        ?array $outcome = null,
        array $packOverrides = [],
        array $ruleOverrides = [],
        string $effectiveFrom = '2026-01-01',
    ): LegalRuleVersion {
        return $this->activeFilingRules(
            [compact('expression', 'outcome', 'ruleOverrides', 'effectiveFrom')],
            $packOverrides,
        )[0];
    }

    /**
     * Several rules in ONE pack, all active, in a pack version published once at the end.
     *
     * §15's merge needs that shape — a jurisdiction's VAT pack carrying both a general rule and a
     * cosmetics-sector rule, each asking for the same filing. It cannot be had by calling
     * `activeFilingRule` twice: publishing a pack version freezes it, and `recordVersion` rightly
     * refuses `pack_version_is_already_published`. So every rule is recorded and activated first
     * and the pack is published once, which is also the order a real curator works in.
     *
     * @param  list<array{expression: array<string, mixed>, outcome?: array<string, mixed>|null, ruleOverrides?: array<string, mixed>, effectiveFrom?: string}>  $specs
     * @param  array<string, mixed>  $packOverrides
     * @return list<LegalRuleVersion>
     */
    private function activeFilingRules(array $specs, array $packOverrides = []): array
    {
        $packs = app(CountryPackRegistry::class);
        $rules = app(LegalRuleRegistry::class);

        [$pack, $packProblems] = $packs->createPack($packOverrides + [
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
        ], $this->curator());

        self::assertSame([], $packProblems);
        self::assertInstanceOf(CountryPack::class, $pack);

        [$packVersion, $versionProblems] = $packs->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertSame([], $versionProblems);
        self::assertInstanceOf(CountryPackVersion::class, $packVersion);

        $active = [];

        foreach ($specs as $spec) {
            $expression = $spec['expression'];

            [$rule, $ruleProblems] = $rules->createRule($pack, ($spec['ruleOverrides'] ?? []) + [
                'key' => 'vat.return',
                'kind' => RuleOutcome::FILING_REQUIREMENT,
                'title' => 'Quarterly return',
                'title_ar' => 'الإقرار الربع سنوي',
            ], $this->curator());

            self::assertSame([], $ruleProblems);
            self::assertInstanceOf(LegalRule::class, $rule);

            [$version, $recordProblems] = $rules->recordVersion($rule, $packVersion, [
                'version_label' => '2026.01',
                'expression' => $expression,
                'inputs' => self::inputsFor($expression),
                // An exemption states a scope rather than a form and a frequency; the spec says
                // which kind of rule this is, and the default is the filing requirement every other
                // caller wants.
                'outcome' => $spec['outcome'] ?? (
                    ($spec['ruleOverrides']['kind'] ?? null) === RuleOutcome::EXEMPTION
                        ? ['scope' => 'Stated by the fixture', 'full' => true]
                        : ['form' => 'VAT-201', 'frequency' => 'quarter']
                ),
                'effective_from' => $spec['effectiveFrom'] ?? '2026-01-01',
            ], $this->curator());

            self::assertSame([], $recordProblems);
            self::assertInstanceOf(LegalRuleVersion::class, $version);

            $rules->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
            $version = $version->fresh() ?? $version;

            $rules->cite($version, (int) $this->acceptedText()->id, 'Article 19(1)');
            $version = $version->fresh() ?? $version;

            [$ruleApproval] = $rules->requestActivation($version, $this->curator());
            self::assertInstanceOf(Approval::class, $ruleApproval);

            [$activated, $activationProblems] = $rules->activate(
                $version,
                $this->approver(),
                (int) $this->decide($ruleApproval)->id,
            );

            self::assertSame([], $activationProblems);
            self::assertInstanceOf(LegalRuleVersion::class, $activated);

            $active[] = $activated;
        }

        $this->publish($packVersion);

        return $active;
    }

    /**
     * A VAT return the general rule requires and a cosmetics exemption lets go of.
     *
     * Returns the exemption's version, so a test can corrupt it. Both rules go into one pack in one
     * call, because publishing a pack version freezes it.
     *
     * @param  array<string, mixed>|null  $outcome
     */
    private function exemptedReturn(?array $outcome = null, string $activityCode = 'cosmetics'): LegalRuleVersion
    {
        [, $exemption] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => [
                    'key' => 'vat.return.exempt',
                    'kind' => RuleOutcome::EXEMPTION,
                    'obligation_identity' => 'vat.return',
                ],
                'outcome' => $outcome ?? ['scope' => 'Cosmetics importers', 'full' => true],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'What this entity does', 'code' => $activityCode],
            provenance: LegalFactKey::VERIFIED,
        );

        return $exemption;
    }

    private function publish(CountryPackVersion $version): void
    {
        $packs = app(CountryPackRegistry::class);

        // Already published, because a second rule went into the same pack. Publishing is a
        // one-way move and asking for it twice is refused, rightly.
        if (($version->fresh()?->status ?? $version->status) === CountryPackVersion::ACTIVE) {
            return;
        }

        $packs->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        [$approval, $problems] = $packs->requestPublication($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$published, $publishProblems] = $packs->publish(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $publishProblems);
        self::assertInstanceOf(CountryPackVersion::class, $published);
    }

    private function decide(Approval $approval): Approval
    {
        app(ScopeSelection::class);
        app(LegalEntityContext::class)->resolve($this->approver());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->approver(),
            (string) $approval->payload_digest,
            null,
            'tax agent',
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $decided);

        // The approval machinery resolves the scope for the approver; the engine's callers do not
        // run as anybody, so the context is put back where these tests expect it.
        $this->resolveForCurator();

        return $decided;
    }

    private function acceptedText(): LegalSourceVersion
    {
        /** @var LegalSource $source */
        $source = LegalSource::query()->create([
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Fixture authority publication',
            'url' => 'https://tax.example.gov/fixture/'.bin2hex(random_bytes(4)),
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'created_by' => $this->curator()->id,
        ]);

        $body = 'Fixture text '.bin2hex(random_bytes(8));

        /** @var LegalSourceVersion $version */
        $version = LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'version_label' => '2026.01',
            'status' => LegalSourceVersion::ACCEPTED,
            'content_digest' => hash('sha256', $body),
            'normalised_digest' => hash('sha256', trim($body)),
            'original_text' => $body,
            'original_language' => 'ar',
            'effective_from' => '2026-01-01',
            'reviewed_by' => $this->curator()->id,
            'reviewed_at' => now(),
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
                'created_by' => $this->curator()->id,
            ],
        );

        return $jurisdiction;
    }

    private function subJurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $emirate */
        $emirate = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE-DU'],
            [
                'parent_id' => $this->jurisdiction()->id,
                'level' => 'emirate',
                'country_code' => 'AE',
                'name' => 'Dubai',
                'name_ar' => 'دبي',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
                'created_by' => $this->curator()->id,
            ],
        );

        return $emirate;
    }

    private function curator(): User
    {
        if ($this->curator === null) {
            $this->seedPermissions();
            $this->curator = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_JURISDICTIONS,
            ]);
        }

        return $this->curator;
    }

    private function approver(): User
    {
        if ($this->approver === null) {
            $this->seedPermissions();
            $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        }

        return $this->approver;
    }

    private function entity(): LegalEntity
    {
        if ($this->entity instanceof LegalEntity) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Obligation Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->curator()->id,
            'legal_entity_id' => $entity->id,
        ]);

        $this->entity = $entity;
        $this->resolveForCurator();

        return $entity;
    }

    /**
     * An entity that exists on paper and not in law.
     *
     * §5 requires a planned entity to work everywhere a registered one does, which is exactly why it
     * has to be excluded here rather than simply absent: it is a real row that a real screen shows.
     */
    private function plannedEntity(): LegalEntity
    {
        /** @var LegalEntity $planned */
        $planned = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Not Yet Formed FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
            'kind' => LegalEntity::KIND_PLANNED,
        ]);

        return $planned;
    }

    private function secondEntity(): LegalEntity
    {
        /** @var LegalEntity $other */
        $other = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Second Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        return $other;
    }

    private function resolveForCurator(): void
    {
        app(CompanyContext::class)->resolve($this->curator());
        app(LegalEntityContext::class)->resolve($this->curator());
    }
}
