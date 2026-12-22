<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntityFact;
use App\Models\LegalPenaltyEstimate;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsARiskRegister;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * A penalty figure comes from an approved rule or does not come at all. Every law here is invented.
 */
final class PenaltyEstimateTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsARiskRegister;
    use RefreshDatabase;
    use SupersedesAnApprovedRule;

    #[Test]
    public function a_rule_somebody_only_drafted_prices_nothing_and_says_why(): void
    {
        $draft = $this->lateFiling(activate: false);
        $risk = $this->lateReturn();

        $refused = $this->estimate($risk, $draft)->assertStatus(422);

        self::assertSame(['not_an_approved_rule:reviewed'], $refused->json('problems'));
        self::assertStringContainsString('has not been approved', (string) $refused->json('details.0.en'));
        self::assertStringContainsString('لم تُعتمد', (string) $refused->json('details.0.ar'));

        self::assertNull($risk->fresh()?->penalty_basis);
        self::assertSame(0, LegalPenaltyEstimate::query()->withoutLegalEntityScope()->count());

        // Nor by hand: a figure said to be estimated from a rule cannot cite one nobody approved.
        $typed = $this->actingAs($this->officer())->postJson('/api/v1/legal/entities/'.$this->company()->id.'/risks', [
            'title' => 'Late', 'title_ar' => 'تأخير', 'description' => 'Late.', 'description_ar' => 'تأخير.',
            'severity' => 'high', 'likelihood' => 'likely', 'provenance' => 'observed', 'detected_on' => '2026-03-12',
            'penalty_amount' => '100', 'penalty_currency' => 'KWD', 'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
            'legal_rule_version_id' => $draft->id,
        ])->assertStatus(422);

        self::assertSame(['a_draft_rule_prices_nothing'], $typed->json('problems'));

        // And it is not offered among the rules that could be asked.
        self::assertSame([], $this->rulesFor($risk)->json('data.rules'));
    }

    #[Test]
    public function an_estimate_made_under_a_rule_since_replaced_comes_out_the_same(): void
    {
        $first = $this->lateFiling();
        $risk = $this->lateReturn();

        $made = $this->estimate($risk, $first)->assertCreated();
        self::assertSame(['400.000', '400.000'], [$made->json('data.figures.low'), $made->json('data.figures.high')]);

        // The law changes: twenty a day from December, and the first version is archived.
        $second = $this->supersedeApprovedRule($first, ['amount' => '20', 'unit' => 'currency:KWD', 'per' => 'day', 'cap' => '1000']);
        self::assertSame(LegalRuleVersion::SUPERSEDED, $first->fresh()?->status);
        $this->travelTo('2027-02-01');

        $history = $this->actingAs($this->officer())->getJson($this->riskUrl($risk, '/penalty-estimates'))->assertOk();

        self::assertTrue($history->json('data.0.comes_out_the_same'));
        self::assertSame('400.000', $history->json('data.0.figures.low'));
        self::assertSame((int) $first->id, $history->json('data.0.rule.rule_version_id'));

        // The same breach asked again is still priced by the law of its own day.
        self::assertSame([(int) $first->id], array_column($this->rulesFor($risk)->json('data.rules'), 'rule_version_id'));
        self::assertSame(['not_in_force_on:2026-01-31'], $this->estimate($risk, $second)->assertStatus(422)->json('problems'));

        $again = $this->estimate($risk, $first)->assertCreated();
        self::assertSame($made->json('data.figures'), $again->json('data.figures'));
    }

    #[Test]
    public function the_figure_goes_on_the_risk_as_an_estimate_and_never_over_a_stated_one(): void
    {
        $rule = $this->lateFiling(['rate' => '5', 'unit' => 'percent', 'per' => 'month', 'basis' => 'the tax unpaid']);
        $risk = $this->lateReturn();

        $this->estimate($risk, $rule, ['base_amount' => '1000', 'base_currency' => 'KWD'])->assertCreated();
        $shown = $this->actingAs($this->officer())->getJson($this->riskUrl($risk))->assertOk();

        // Forty days is one month or two, and the rule does not say which.
        self::assertSame(['50.000000', '100.000000', true, false], [
            $shown->json('data.penalty.low'), $shown->json('data.penalty.high'),
            $shown->json('data.penalty.is_band'), $shown->json('data.penalty.is_imposed'),
        ]);
        self::assertSame('expected', $shown->json('data.penalty.basis'));
        self::assertSame((int) $rule->id, $shown->json('data.penalty_rule.rule_version_id'));

        $imposed = $this->recorded([
            'jurisdiction_id' => $this->kuwait()->id,
            'penalty_amount' => '75', 'penalty_currency' => 'KWD', 'penalty_basis' => RiskVocabulary::IMPOSED,
        ]);

        self::assertSame(['a_stated_penalty_is_not_estimated'], $this->estimate($imposed, $rule)->assertStatus(422)->json('problems'));
        self::assertSame('75.000000', $imposed->fresh()?->penalty_amount);
    }

    #[Test]
    public function a_rule_that_does_not_reach_this_breach_is_refused_by_name(): void
    {
        $elsewhere = $this->approvedRule(
            $this->place('AE', 'United Arab Emirates', 'الإمارات'), 'penalty', self::DAILY, key: 'penalty.elsewhere', packCode: 'AE.penalties', topic: 'penalties',
        );
        $freeZone = $this->approvedRule(
            $this->kuwait(), 'penalty', self::DAILY, key: 'penalty.zone', packCode: 'KW.zone', topic: 'licensing',
            expression: ['compare' => ['input' => 'staff', 'op' => '>', 'value' => 100]],
            inputs: ['staff' => ['type' => 'integer', 'source' => 'fact', 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        );
        $rate = $this->approvedRule($this->kuwait(), 'rate', ['rate' => '5', 'unit' => 'percent'], key: 'vat.standard', packCode: 'KW.vat');
        $risk = $this->lateReturn();

        self::assertSame(['another_jurisdictions_rule'], $this->estimate($risk, $elsewhere)->assertStatus(422)->json('problems'));
        self::assertSame(['not_a_penalty_rule'], $this->estimate($risk, $rate)->assertStatus(422)->json('problems'));

        // Nobody has recorded how many people it employs, so whether this one applies is not known.
        // It can still be worked out, and the answer says what it is waiting for.
        $open = $this->rulesFor($risk);
        self::assertSame(['unknown', ['staff']], [$open->json('data.rules.0.applies'), array_column($open->json('data.rules.0.waiting_for'), 'input')]);

        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->company()->id, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            'value' => ['count' => 6], 'provenance' => LegalFactKey::OBSERVED, 'effective_from' => '2025-01-01',
        ]);

        self::assertSame(['this_rule_does_not_apply'], $this->estimate($risk, $freeZone)->assertStatus(422)->json('problems'));
    }

    /** A city's company answers to the country the city is in, and to no other city's rules. */
    #[Test]
    public function a_countrys_penalty_prices_a_breach_in_one_of_its_cities(): void
    {
        $national = $this->lateFiling();
        $city = fn (string $code, string $name): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'municipality', 'country_code' => 'KW', 'parent_id' => $this->kuwait()->id,
            'name' => $name, 'name_ar' => $name, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $risk = $this->recorded(['jurisdiction_id' => $city('KW-HA', 'Hawalli')->id]);
        $next = $this->approvedRule($city('KW-JA', 'Jahra'), 'penalty', self::DAILY, key: 'penalty.city', packCode: 'KW-JA.penalties', topic: 'penalties');

        self::assertSame([(int) $national->id], array_column($this->rulesFor($risk)->json('data.rules'), 'rule_version_id'));
        self::assertSame('400.000', $this->estimate($risk, $national)->assertCreated()->json('data.figures.low'));
        self::assertSame(['another_jurisdictions_rule'], $this->estimate($risk, $next)->assertStatus(422)->json('problems'));
    }

    #[Test]
    public function the_days_late_are_withheld_with_the_amount_they_would_give_away(): void
    {
        $risk = $this->lateReturn();
        $this->estimate($risk, $this->lateFiling())->assertCreated();

        $seen = $this->actingAs($this->person('clerk', [Permissions::LEGAL_MANAGE_OBLIGATIONS]))
            ->getJson($this->riskUrl($risk, '/penalty-estimates'))->assertOk();

        self::assertNull($seen->json('data.0.figures'));
        self::assertTrue($seen->json('data.0.exposure_withheld'));
        self::assertSame('10', $seen->json('data.0.terms.amount'));

        foreach (['400.000', '2026-03-12', 'days_late'] as $given) {
            self::assertStringNotContainsString($given, str_replace('recorded_at', '', (string) json_encode($seen->json('data.0'))));
        }

        // Asking for one answers with an amount, so it takes the same grant.
        $this->actingAs($this->person('clerk', []))->postJson($this->riskUrl($risk, '/penalty-estimates'), ['legal_rule_version_id' => 1])->assertForbidden();
    }

    #[Test]
    public function two_estimates_a_curator_called_alternatives_are_never_added_up(): void
    {
        $fixed = $this->approvedRule($this->kuwait(), 'penalty', ['amount' => '100', 'unit' => 'currency:KWD'], key: 'penalty.fixed', packCode: 'KW.penalties', topic: 'penalties', publish: false);
        $daily = $this->approvedRule($this->kuwait(), 'penalty', self::DAILY, key: 'penalty.daily', packCode: 'KW.penalties', topic: 'penalties');

        foreach ([$fixed, $daily] as $version) {
            $version->rule()->update(['exclusivity_group' => 'late-filing']);
        }

        $this->estimate($this->lateReturn(), $fixed)->assertCreated();
        $this->estimate($this->lateReturn(), $daily)->assertCreated();

        $exposure = $this->actingAs($this->officer())
            ->getJson('/api/v1/legal/entities/'.$this->company()->id.'/penalty-exposure?from=2026-01-01&to=2026-12-31')
            ->assertOk();

        // One of the two, so the range they bound. Never 500.
        self::assertSame(['range', '100.000', '400.000'], [
            $exposure->json('data.potential.state'), $exposure->json('data.potential.low'), $exposure->json('data.potential.high'),
        ]);
    }

    #[Test]
    public function an_estimate_is_reached_through_its_own_risk_and_changes_never(): void
    {
        $risk = $this->lateReturn();
        $this->estimate($risk, $this->lateFiling())->assertCreated();

        $theirs = $this->anotherCompany('Someone Else', 'غيرهم');
        $stranger = $this->person('stranger', [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], $theirs);

        $this->actingAs($stranger)->getJson($this->riskUrl($risk, '/penalty-estimates'))->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/legal/entities/'.$theirs->id.'/risks/'.$risk->id.'/penalty-estimates')->assertNotFound();

        $kept = LegalPenaltyEstimate::query()->withoutLegalEntityScope()->sole();
        $this->expectExceptionMessage('record of a calculation');
        $kept->forceFill(['low' => '1'])->save();
    }

    private const DAILY = ['amount' => '10', 'unit' => 'currency:KWD', 'per' => 'day'];

    /** @param  array<string, mixed>  $outcome */
    private function lateFiling(array $outcome = self::DAILY, bool $activate = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->kuwait(), RuleOutcome::PENALTY, $outcome,
            key: 'penalty.late_filing', packCode: 'KW.penalties', topic: 'penalties', activate: $activate,
        );
    }

    private function kuwait(): Jurisdiction
    {
        return $this->place('KW', 'Kuwait', 'الكويت');
    }

    private function lateReturn(): LegalRisk
    {
        return $this->recorded(['jurisdiction_id' => $this->kuwait()->id]);
    }

    /** @param  array<string, mixed>  $with */
    private function estimate(LegalRisk $risk, LegalRuleVersion $rule, array $with = []): TestResponse
    {
        return $this->actingAs($this->officer())->postJson($this->riskUrl($risk, '/penalty-estimates'), $with + [
            'legal_rule_version_id' => $rule->id, 'late_from' => '2026-01-31', 'late_until' => '2026-03-12',
        ]);
    }

    private function rulesFor(LegalRisk $risk): TestResponse
    {
        return $this->actingAs($this->officer())
            ->getJson($this->riskUrl($risk, '/penalty-rules?late_from=2026-01-31'))->assertOk();
    }
}
