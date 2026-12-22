<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalEntityFact;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsARiskRegister;
use Tests\TestCase;

/**
 * A risk is a breach only of a rule that reaches the company. What nobody knows is unknown, never
 * met, and confirms nothing. Every law here is invented.
 */
final class RiskConditionsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsARiskRegister;
    use RefreshDatabase;

    private const STAFF = ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]];

    private const LATE_BY = ['late_by' => [
        'type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED, 'label' => 'Days it was late', 'label_ar' => 'أيام التأخير',
    ]];

    #[Test]
    public function what_nobody_recorded_is_unknown_and_never_met_and_confirms_nothing(): void
    {
        $risk = $this->breachOf($this->ruleOnStaff());

        self::assertSame(['staff' => 'unknown'], $this->statesOf($risk));
        $shown = $this->shown($risk);
        self::assertSame(['unknown', 'unknown'], [$shown->json('data.applicability.answer'), $shown->json('data.applicability.trace.state')]);
        self::assertSame(['staff'], array_column($shown->json('data.applicability.missing'), 'input'));
        self::assertSame('/legal/entities/'.$risk->legal_entity_id.'/who', $shown->json('data.applicability.missing.0.remediation.path'));

        $refused = $this->confirm($risk)->assertStatus(422);
        self::assertSame(['a_condition_is_not_known'], $refused->json('problems'));
        self::assertNotSame('', (string) $refused->json('details.0.ar'));
        self::assertSame(RiskVocabulary::POSSIBLE, $risk->fresh()?->determination);
        self::assertSame(0, AuditLog::query()->where('action', RiskRegister::PROMOTED)->count());

        // Somebody records it, and the same check comes out differently.
        $this->staffOf(25);
        self::assertSame('unknown', $this->shown($risk)->json('data.applicability.answer'), 'a page that is only read must not decide again');
        self::assertSame('matched', $this->check($risk)->assertOk()->json('data.answer'));

        $this->confirm($risk)->assertOk();
        self::assertSame(['staff' => 'matched'], $this->statesOf($risk));
        self::assertFalse($this->shown($risk)->json('data.applicability.may_change'));
        self::assertSame(['a_confirmed_risk_keeps_its_rule'], $this->check($risk)->assertStatus(422)->json('problems'));
    }

    #[Test]
    public function a_risk_is_looked_at_again_when_it_is_confirmed(): void
    {
        $this->staffOf(25);
        $risk = $this->breachOf($this->ruleOnStaff());
        self::assertSame(['staff' => 'matched'], $this->statesOf($risk));

        // The record is put right after the check. What was true of it then confirms nothing now.
        LegalEntityFact::query()->withoutLegalEntityScope()->update(['value' => ['count' => 3]]);

        self::assertSame(['a_condition_does_not_hold'], $this->confirm($risk)->assertStatus(422)->json('problems'));
    }

    #[Test]
    public function an_authority_may_decide_what_this_record_cannot(): void
    {
        $this->staffOf(3);
        $risk = $this->breachOf($this->ruleOnStaff());
        self::assertSame('not_matched', $this->shown($risk)->json('data.applicability.answer'));

        $this->confirm($risk, ['determining_document' => '   '])->assertStatus(422);
        $this->confirm($risk, ['determining_document' => 'FIX-DECISION-1'])->assertOk();

        // The finding stands on the document, and the trace still says what was not shown here.
        self::assertSame(['staff' => 'not_matched'], $this->statesOf($risk));
        self::assertSame('FIX-DECISION-1', $risk->fresh()?->determining_document);
    }

    #[Test]
    public function nobody_sends_a_condition_or_what_it_came_to(): void
    {
        $send = fn (array $more): TestResponse => $this->actingAs($this->officer())->postJson('/api/v1/legal/entities/'.$this->company()->id.'/risks', $more + [
            'title' => 'Late', 'title_ar' => 'تأخير', 'description' => 'Late.', 'description_ar' => 'تأخير.',
            'severity' => 'high', 'likelihood' => 'likely', 'provenance' => 'observed', 'detected_on' => '2026-03-12',
            'legal_rule_version_id' => $this->ruleOnStaff()->id,
        ]);

        foreach ([['conditions' => ['staff' => 25]], ['condition_trace' => ['answer' => 'matched']]] as $typed) {
            self::assertContains('conditions_are_the_rules_own', $send($typed)->assertStatus(422)->json('problems'));
        }

        self::assertSame(0, LegalRisk::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function the_database_keeps_an_open_condition_from_standing_as_a_finding(): void
    {
        $risk = $this->breachOf($this->ruleOnStaff());

        $this->expectException(QueryException::class);
        LegalRisk::query()->withoutLegalEntityScope()->whereKey($risk->id)->update([
            'determination' => RiskVocabulary::ESTABLISHED, 'attested_by' => $this->officer()->id, 'attested_at' => now(),
        ]);
    }

    #[Test]
    public function what_only_a_person_knows_is_asked_for_this_one_breach(): void
    {
        $rule = $this->rule(['compare' => ['input' => 'late_by', 'op' => '>', 'value' => 10]], self::LATE_BY);
        [$one, $another] = [$this->breachOf($rule), $this->breachOf($rule)];

        $asks = $this->shown($one)->json('data.applicability.asks');
        self::assertSame([['late_by', 'Days it was late', 'أيام التأخير', null]], array_map(static fn (array $ask): array => [$ask['input'], $ask['label'], $ask['label_ar'], $ask['value']], $asks));

        self::assertSame(['not_an_answer:late_by'], $this->check($one, ['answers' => ['late_by' => 'very']])->assertStatus(422)->json('problems'));
        self::assertSame(['not_asked:staff'], $this->check($one, ['answers' => ['staff' => '25']])->assertStatus(422)->json('problems'));
        self::assertSame('matched', $this->check($one, ['answers' => ['late_by' => '12']])->assertOk()->json('data.answer'));
        self::assertSame('unknown', $this->shown($another)->json('data.applicability.answer'), 'an answer about one breach reached another');

        // Asked again with nothing sent, the answer is kept. Taken back, the condition is open again.
        self::assertSame('matched', $this->check($one)->assertOk()->json('data.answer'));
        self::assertSame('matched', $this->check($one, ['answers' => []])->assertOk()->json('data.answer'));
        self::assertSame('unknown', $this->check($one, ['answers' => ['late_by' => null]])->assertOk()->json('data.answer'));

        // The words of an answer are for whoever may read what the risk itself says.
        $this->check($one, ['answers' => ['late_by' => '12']])->assertOk();
        $clerk = $this->shown($one, $this->person('clerk', []));
        self::assertSame(['matched', null, true], [$clerk->json('data.applicability.answer'), $clerk->json('data.applicability.asks.0.value'), $clerk->json('data.applicability.asks.0.is_answered')]);
        self::assertStringNotContainsString('12', (string) json_encode($clerk->json('data.applicability.trace.because')));

        // And the history says how it came out, never what was said.
        $kept = AuditLog::query()->where('action', RiskRegister::RULE_CHECKED)->latest('id')->firstOrFail();
        self::assertSame(['from' => 'unknown', 'to' => 'matched'], $kept->changes['conditions']);
        self::assertStringNotContainsString('late_by', (string) json_encode([$kept->changes, $kept->context]));
    }

    #[Test]
    public function what_a_protected_record_holds_is_never_shown(): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->company()->id, 'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Quillfeather Holdings', 'percentage' => '73.25'], 'provenance' => LegalFactKey::OBSERVED, 'effective_from' => '2025-01-01',
        ]);
        $risk = $this->breachOf($this->rule(['compare' => ['input' => 'share', 'op' => '>=', 'value' => '50']], [
            'share' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::SHAREHOLDER, 'unit' => 'percent'],
        ]));

        self::assertSame(['share' => 'matched'], $this->statesOf($risk));
        $said = (string) json_encode([$this->shown($risk)->json('data.applicability'), $risk->fresh()?->conditions, $risk->fresh()?->condition_trace]);
        self::assertStringNotContainsString('73.25', $said);
        self::assertStringNotContainsString('Quillfeather', $said);
    }

    #[Test]
    public function only_an_approved_rule_of_the_place_that_was_in_force_that_day_is_named(): void
    {
        $here = $this->ruleOnStaff();
        $elsewhere = $this->rule(['always' => true], [], place: $this->place('AE', 'Fixture Emirates', 'إمارات الاختبار'), pack: 'AE.staff');
        $draft = $this->rule(['always' => true], [], key: 'staff.draft', pack: 'KW.draft', topic: 'licensing', activate: false);
        $risk = $this->recorded(['jurisdiction_id' => $this->kuwait()->id]);

        self::assertSame([$here->id], array_column($this->offered($risk)->json('data.rules'), 'rule_version_id'));
        self::assertSame(['missing:legal_rule_version_id'], $this->check($risk)->assertStatus(422)->json('problems'));
        self::assertSame(['another_jurisdictions_rule'], $this->check($risk, ['legal_rule_version_id' => $elsewhere->id])->assertStatus(422)->json('problems'));
        self::assertSame(['not_an_approved_rule:reviewed'], $this->check($risk, ['legal_rule_version_id' => $draft->id])->assertStatus(422)->json('problems'));
        self::assertSame(['not_in_force_on:2025-06-30'], $this->check($risk, ['legal_rule_version_id' => $here->id, 'happened_on' => '2025-06-30'])->assertStatus(422)->json('problems'));
        self::assertSame([null, null], [$risk->fresh()?->legal_rule_version_id, $risk->fresh()?->condition_trace], 'something refused was written');

        $named = $this->check($risk, ['legal_rule_version_id' => $here->id, 'happened_on' => '2026-02-01'])->assertOk();
        self::assertSame(['2026-02-01', 'the_day_it_happened'], [$named->json('data.on'), $named->json('data.on_because')]);

        // Taken back, it is read on the day it was found.
        $again = $this->check($risk, ['happened_on' => null])->assertOk();
        self::assertSame(['2026-03-12', 'the_day_it_was_found'], [$again->json('data.on'), $again->json('data.on_because')]);
    }

    #[Test]
    public function a_risk_recorded_without_a_place_is_given_one_with_its_rule_and_keeps_it(): void
    {
        $rule = $this->ruleOnStaff();
        $risk = $this->recorded();

        self::assertSame([], $this->offered($risk)->json('data.rules'));
        self::assertSame(['a_rule_needs_a_jurisdiction'], $this->check($risk, ['legal_rule_version_id' => $rule->id])->assertStatus(422)->json('problems'));

        $this->check($risk, ['legal_rule_version_id' => $rule->id, 'jurisdiction_id' => $this->kuwait()->id])->assertOk();
        self::assertSame($this->kuwait()->id, $risk->fresh()?->jurisdiction_id);

        // A place already on the risk is not moved by naming a rule.
        $this->check($risk, ['jurisdiction_id' => $this->place('AE', 'Fixture Emirates', 'إمارات الاختبار')->id])->assertOk();
        self::assertSame($this->kuwait()->id, $risk->fresh()?->jurisdiction_id);
    }

    #[Test]
    public function another_companys_risk_is_not_found_and_a_reader_checks_nothing(): void
    {
        $rule = $this->ruleOnStaff();
        $risk = $this->breachOf($rule);
        $other = $this->anotherCompany('Harbour Milk', 'حليب المرفأ');

        // Before anything that was sent is read: a wrong body must not say that the risk exists.
        foreach ([$risk->legal_entity_id, $other->id] as $at) {
            $url = '/api/v1/legal/entities/'.$at.'/risks/'.$risk->id;
            $stranger = $this->person('stranger', [Permissions::LEGAL_MANAGE_OBLIGATIONS], $other);

            $this->actingAs($stranger)->getJson($url.'/rules?happened_on=never')->assertNotFound();
            $this->actingAs($stranger)->putJson($url.'/rule', ['happened_on' => 'never'])->assertNotFound();
        }

        $clerk = $this->person('clerk', []);
        $this->actingAs($clerk)->getJson($this->riskUrl($risk, '/rules'))->assertOk();
        $this->actingAs($clerk)->putJson($this->riskUrl($risk, '/rule'), [])->assertForbidden();
        self::assertSame(0, AuditLog::query()->where('action', RiskRegister::RULE_CHECKED)->count());
    }

    // ------------------------------------------------------------------------------------

    private function kuwait(): Jurisdiction
    {
        return $this->place('KW', 'Fixture Kuwait', 'كويت الاختبار');
    }

    /**
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     */
    private function rule(array $expression, array $inputs, string $key = 'staff.register', string $pack = 'KW.staff', string $topic = 'payroll_and_social', ?Jurisdiction $place = null, bool $activate = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $place ?? $this->kuwait(), RuleOutcome::RECORD_KEEPING, ['years' => 5, 'scope' => 'the fixture papers'],
            key: $key, packCode: $pack, topic: $topic, expression: $expression, inputs: $inputs, activate: $activate,
        );
    }

    private function ruleOnStaff(): LegalRuleVersion
    {
        return $this->onStaff ??= $this->rule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]], self::STAFF);
    }

    private ?LegalRuleVersion $onStaff = null;

    private function breachOf(LegalRuleVersion $rule): LegalRisk
    {
        $risk = $this->recorded(['jurisdiction_id' => $this->kuwait()->id, 'legal_rule_version_id' => $rule->id]);

        app(LegalEntityContext::class)->resolve($this->officer()->fresh());
        [, $problems] = app(RiskRegister::class)->attachEvidence($risk, [
            'kind' => 'filing_receipt', 'reference' => 'FIX-1', 'provenance' => 'fixture',
        ], $this->officer());
        self::assertSame([], $problems);

        return $risk;
    }

    private function staffOf(int $count): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->company()->id, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            'value' => ['count' => $count], 'provenance' => LegalFactKey::OBSERVED, 'effective_from' => '2025-01-01',
        ]);
    }

    /** @return array<string, string> what is kept on the risk itself, condition by condition */
    private function statesOf(LegalRisk $risk): array
    {
        return array_column($risk->fresh()?->condition_trace['conditions'] ?? [], 'state', 'input');
    }

    private function shown(LegalRisk $risk, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->officer())->getJson($this->riskUrl($risk))->assertOk();
    }

    private function offered(LegalRisk $risk): TestResponse
    {
        return $this->actingAs($this->officer())->getJson($this->riskUrl($risk, '/rules'))->assertOk();
    }

    /** @param  array<string, mixed>  $said */
    private function check(LegalRisk $risk, array $said = []): TestResponse
    {
        return $this->actingAs($this->officer())->putJson($this->riskUrl($risk, '/rule'), $said);
    }

    /** @param  array<string, mixed>  $with */
    private function confirm(LegalRisk $risk, array $with = []): TestResponse
    {
        return $this->actingAs($this->officer())->postJson($this->riskUrl($risk, '/promotion'), $with + ['determination' => RiskVocabulary::ESTABLISHED]);
    }
}
