<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Guardrails\DecisionDesk;
use App\Domain\Legal\Guardrails\EntityStanding;
use App\Domain\Legal\Guardrails\FindingReader;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailOutcome;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Domain\Legal\Guardrails\PolicyRegistry;
use App\Domain\Legal\Guardrails\ReadsFindings;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleInputs;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;

/**
 * What happens to an operation when a policy speaks about it.
 *
 * Every case counts how many times the operation itself ran, because that is the only thing a
 * guardrail is for. An answer that says "held" over an operation that went ahead is the failure this
 * file exists to catch.
 */
final class GuardrailGateTest extends TestCase
{
    use GuardrailWorld;
    use RefreshDatabase;

    private int $ran = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();

        // The invented accounts never synchronised, which is a finding of its own. One case is
        // about that; the others are not.
        $this->app->instance(IntegrationSignal::class, new IntegrationSignal);
    }

    // ------------------------------------------------------------------ advice

    #[Test]
    public function with_nothing_on_record_and_no_policy_nothing_is_written(): void
    {
        $outcome = $this->attempt($this->staff());

        self::assertSame(1, $this->ran);
        self::assertSame('proceeded', $outcome->effect);
        self::assertSame(0, $this->decisions());
    }

    /** The owner's default: find it, say it, and neither stop the operation nor change anything. */
    #[Test]
    public function a_breach_with_no_policy_is_said_and_stops_and_changes_nothing(): void
    {
        $risk = $this->establishedBreach($this->ruleInForce());
        $before = LegalRisk::query()->withoutGlobalScopes()->findOrFail($risk->id)->getAttributes();

        $outcome = $this->attempt($this->staff());

        self::assertSame(1, $this->ran);
        self::assertTrue($outcome->warned());
        self::assertSame(['violation', 'warn', null], [
            $outcome->governing()?->finding, $outcome->governing()?->posture, $outcome->governing()?->legal_guardrail_policy_version_id,
        ]);
        self::assertStringContainsString('advice only', (string) $outcome->governing()?->reason_en);
        self::assertStringContainsString('تنبيه فقط', (string) $outcome->governing()?->reason_ar);
        self::assertSame($before, LegalRisk::query()->withoutGlobalScopes()->findOrFail($risk->id)->getAttributes());
        self::assertSame(0, $this->waitingApprovals());
    }

    #[Test]
    public function with_no_policy_a_breach_of_no_named_rule_is_said_too(): void
    {
        $this->establishedBreach();

        self::assertSame(['warned', 'violation'], [$this->attempt($this->staff())->effect, $this->last()->finding]);
    }

    /** What nobody confirmed is written down, and so is a breach of a rule nobody may rely on any more. */
    #[Test]
    public function with_no_policy_nothing_less_than_a_confirmed_breach_is_said_aloud(): void
    {
        $rule = $this->ruleInForce();
        $this->suspectedBreach($rule);
        self::assertSame(['proceeded', 'suspected'], [$this->attempt($this->staff())->effect, $this->last()->finding]);

        $this->lateDutyWithNothingOnFile($rule);
        $this->suspectedBreach($rule, provenance: 'ai_proposed');
        self::assertSame('proceeded', $this->attempt($this->staff())->effect);

        $this->establishedBreach($rule);
        self::assertSame('warned', $this->attempt($this->staff())->effect);

        LegalSource::query()->whereIn('id', $rule->sourceVersions()->pluck('legal_source_id'))->update(['monitoring_state' => 'unreachable']);
        self::assertSame(['proceeded', 'rule_stale'], [$this->attempt($this->staff())->effect, $this->last()->finding]);
        self::assertSame(4, $this->ran);
    }

    /** Silence is a policy somebody writes. */
    #[Test]
    public function a_policy_that_only_watches_keeps_the_platform_quiet(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'observe']));

        $outcome = $this->attempt($this->staff());

        self::assertSame([1, 'proceeded', 'violation'], [$this->ran, $outcome->effect, $outcome->governing()?->finding]);
        self::assertStringContainsString('No policy stops', (string) $outcome->governing()?->reason_en);
    }

    #[Test]
    public function advice_lets_the_operation_through_and_changes_nothing(): void
    {
        $risk = $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'warn']));
        $before = LegalRisk::query()->withoutGlobalScopes()->findOrFail($risk->id)->getAttributes();

        $outcome = $this->attempt($this->staff());

        self::assertSame(1, $this->ran);
        self::assertTrue($outcome->warned());
        self::assertStringContainsString('Export control', (string) $outcome->governing()?->reason_en);
        self::assertStringContainsString('ضبط التصدير', (string) $outcome->governing()?->reason_ar);
        self::assertSame($before, LegalRisk::query()->withoutGlobalScopes()->findOrFail($risk->id)->getAttributes());
        self::assertSame(0, $this->waitingApprovals());
    }

    #[Test]
    public function the_same_answer_is_not_written_twice_in_an_hour(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $actor = $this->staff();

        $this->attempt($actor);
        $this->attempt($actor);
        self::assertSame(1, $this->decisions());

        $this->travel(61)->minutes();
        $this->attempt($actor);
        self::assertSame(2, $this->decisions());
        self::assertSame(3, $this->ran);
    }

    #[Test]
    public function a_note_that_cannot_be_written_never_costs_anybody_their_work(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $actor = $this->staff();
        DB::statement('ALTER TABLE legal_guardrail_decisions ADD CONSTRAINT nothing_fits CHECK (false) NOT VALID');

        $outcome = $this->attempt($actor);

        self::assertSame(1, $this->ran);
        self::assertSame('proceeded', $outcome->effect);
    }

    // ------------------------------------------------------------------ holding

    #[Test]
    public function a_hold_does_nothing_and_asks_for_a_person(): void
    {
        $this->holdingPolicy();
        $actor = $this->staff();

        $outcome = $this->attempt($actor);

        self::assertSame(0, $this->ran, 'a held operation ran');
        self::assertSame('held', $outcome->effect);

        $approval = $outcome->approval();
        self::assertSame(['pending', 'legal.guardrail.release', $actor->id], [$approval?->status, $approval?->operation, $approval?->requested_by]);
        self::assertSame($outcome->governing()?->id, $approval?->subject_id);

        // Asking again while it waits is the same question and gets the same hold.
        $again = $this->attempt($actor);
        self::assertSame($outcome->governing()?->id, $again->governing()?->id);
        self::assertSame([1, 1], [$this->decisions(), $this->waitingApprovals()]);
    }

    /** The sentence is what somebody reads, so it leaves no room for a rule nobody named. */
    #[Test]
    public function a_breach_of_no_named_rule_is_held_for_and_no_rule_is_spoken_of(): void
    {
        $this->establishedBreach();
        $this->policyInForce($this->about(), self::says('approval'));

        $held = $this->attempt($this->staff())->governing();

        self::assertSame('held', $held?->effect);
        self::assertStringContainsString('holds this while an established breach is on record.', (string) $held->reason_en);
        self::assertStringContainsString('ما دامت في السجلات مخالفة ثابتة.', (string) $held->reason_ar);
        self::assertStringNotContainsString("\u{2068}\u{2069}", $held->reason_en.$held->reason_ar);
    }

    /** A warning never names the rule, so the sentence it has does for this as well. */
    #[Test]
    public function a_warning_about_a_breach_of_no_named_rule_is_a_sentence_too(): void
    {
        $this->establishedBreach();
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'warn']));

        $warned = $this->attempt($this->staff())->governing();

        self::assertSame('warned', $warned?->effect);
        self::assertStringContainsString('points to an established breach on record. The operation went ahead.', (string) $warned->reason_en);
        self::assertStringContainsString('مخالفة ثابتة', (string) $warned->reason_ar);
    }

    #[Test]
    public function what_one_person_released_happens_exactly_once(): void
    {
        $this->holdingPolicy();
        $actor = $this->staff();

        $held = $this->attempt($actor);
        $this->approveAs($this->officer(), (int) $held->approval()?->id);

        $released = $this->attempt($actor);
        self::assertSame([1, 'released'], [$this->ran, $released->effect]);
        self::assertStringContainsString('released it, once', (string) $released->governing()?->reason_en);

        $third = $this->attempt($actor);
        self::assertSame([1, 'held'], [$this->ran, $third->effect], 'one release let it through twice');
        self::assertNotSame($held->approval()?->id, $third->approval()?->id);
    }

    #[Test]
    public function a_release_covers_the_request_somebody_read_and_no_other(): void
    {
        $this->holdingPolicy();
        $actor = $this->staff();
        $this->approveAs($this->officer(), (int) $this->attempt($actor)->approval()?->id);

        // Another report, the same one in another shape, the same one over other rows, another person.
        self::assertSame('held', $this->attempt($actor, 'customer_balances')->effect);
        self::assertSame('held', $this->attempt($actor, request: ['format' => 'xlsx'])->effect);
        self::assertSame('held', $this->attempt($actor, request: ['format' => 'csv', 'warehouse_id' => 7])->effect);
        self::assertSame('held', $this->attempt($this->staff())->effect);
        self::assertSame(0, $this->ran);

        self::assertSame('released', $this->attempt($actor)->effect);
    }

    #[Test]
    public function a_new_breach_undoes_a_release_that_was_given_before_it(): void
    {
        $rule = $this->ruleInForce();
        $this->holdingPolicy($rule);
        $actor = $this->staff();
        $this->approveAs($this->officer(), (int) $this->attempt($actor)->approval()?->id);

        $this->establishedBreach($rule, severity: RiskVocabulary::CRITICAL);

        self::assertSame('held', $this->attempt($actor)->effect);
        self::assertSame(0, $this->ran, 'somebody agreed to one breach and was taken to have agreed to two');
    }

    #[Test]
    public function an_operation_that_turned_out_to_be_invalid_spends_no_release(): void
    {
        $this->holdingPolicy();
        $actor = $this->staff();
        $this->approveAs($this->officer(), (int) $this->attempt($actor)->approval()?->id);

        $this->actAs($actor);
        [$outcome, $answer] = $this->guardrails()->run($this->exportBy($actor), static fn (): int => 422, static fn (int $status): bool => $status < 400);
        self::assertSame([422, 'proceeded'], [$answer, $outcome->effect]);
        self::assertSame(1, $this->decisions(), 'something that did not happen was written down as though it had');

        self::assertSame('released', $this->attempt($actor)->effect);
        self::assertSame(1, $this->ran);
    }

    #[Test]
    public function nobody_releases_their_own_operation(): void
    {
        $this->holdingPolicy();
        $officer = $this->officer();
        $held = $this->attempt($officer);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $held->approval()?->id, $this->actAs($officer), (string) $held->approval()?->payload_digest,
        );

        self::assertNull($decided);
        self::assertSame(['needs_a_second_person'], $problems);
    }

    #[Test]
    public function a_refusal_to_release_stands_for_a_day(): void
    {
        $this->holdingPolicy();
        $actor = $this->staff();
        $held = $this->attempt($actor);
        $officer = $this->actAs($this->officer());
        app(ApprovalGate::class)->reject((int) $held->approval()?->id, $officer, (string) $held->approval()?->payload_digest, 'Not before the return is in.');

        $again = $this->attempt($actor);
        self::assertSame(['held', 'rejected', $held->governing()?->id], [$again->effect, $again->approval()?->status, $again->governing()?->id]);
        self::assertSame(0, $this->waitingApprovals(), 'the question went straight back to the person who had answered it');

        $this->travel(25)->hours();
        self::assertSame('pending', $this->attempt($actor)->approval()?->status);
        self::assertSame(0, $this->ran);
    }

    // ------------------------------------------------------------------ refusing

    #[Test]
    public function a_refusal_names_its_policy_and_its_rule_and_leaves_the_next_operation_alone(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->refusingPolicy($rule);
        $actor = $this->staff();

        $outcome = $this->attempt($actor);
        $decision = $outcome->governing();

        self::assertSame([0, 'blocked'], [$this->ran, $outcome->effect]);
        self::assertStringContainsString('Export control', (string) $decision?->reason_en);
        self::assertStringContainsString((string) $rule->version_label, (string) $decision?->reason_en);
        self::assertStringContainsString((string) $rule->version_label, (string) $decision?->reason_ar);
        self::assertSame([$rule->id, 'block'], [$decision?->legal_rule_version_id, $decision?->trace['posture']]);

        // Another operation of the same company, and the same operation in another company.
        $this->actAs($actor);
        [$closing] = $this->guardrails()->run(new GuardrailAttempt('closing.advance', $actor, [$this->company->id], [], 'closing_period:1'), $this->operation());
        self::assertFalse($closing->stopped());

        $elsewhere = $this->staff(companyIds: [$this->otherCompany->id]);
        $this->actAs($elsewhere);
        [$other] = $this->guardrails()->run(new GuardrailAttempt('export.produce', $elsewhere, [$this->otherCompany->id], [], 'report:sales_summary'), $this->operation());
        self::assertFalse($other->stopped());
        self::assertSame(2, $this->ran);
    }

    #[Test]
    public function the_answer_never_says_what_the_record_says(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->refusingPolicy($rule);

        $decision = $this->attempt($this->staff())->governing();
        $written = json_encode([$decision?->getAttributes(), AuditLog::query()->where('action', 'like', 'legal.guardrail%')->get()->toArray()], JSON_UNESCAPED_UNICODE);

        foreach (['Zephyr', 'Quillfeather', 'زفير', 'كويلفيذر'] as $secret) {
            self::assertStringNotContainsString($secret, (string) $written);
        }
    }

    #[Test]
    public function a_file_over_two_companies_stops_when_either_one_does(): void
    {
        $this->holdingPolicy();
        $both = $this->staff([Permissions::REPORTS_VIEW_COMBINED], [$this->company->id, $this->otherCompany->id]);
        $this->actAs($both, [$this->company->id, $this->otherCompany->id]);

        [$outcome] = $this->guardrails()->run(
            new GuardrailAttempt('export.produce', $both, [$this->company->id, $this->otherCompany->id], [], 'report:sales_summary'),
            $this->operation(),
        );

        self::assertSame([0, 'held'], [$this->ran, $outcome->effect]);
        // Only the one that stopped it. Writing "went ahead" for the other would be a lie.
        self::assertSame([$this->entity->id], array_map(static fn ($d): ?int => $d->legal_entity_id, $outcome->decisions));
    }

    #[Test]
    public function every_time_means_every_time_and_the_firmest_of_several_answers_governs(): void
    {
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));

        $outcome = $this->attempt($this->staff());
        self::assertSame([0, 'held', 'none'], [$this->ran, $outcome->effect, $outcome->governing()?->finding]);

        // A gentler policy about one severity speaks about that breach. The attempt is still held.
        $this->establishedBreach($this->ruleInForce(), severity: RiskVocabulary::CRITICAL);
        $this->policyInForce($this->about(over: ['severity' => 'critical']), self::says('advisory', ['advice' => 'warn']));

        self::assertSame('held', $this->attempt($this->staff())->effect);
        self::assertSame(0, $this->ran);
    }

    // ------------------------------------------------------------------ what is not known

    #[Test]
    public function when_nobody_can_say_the_rule_applies_nothing_is_stopped_and_nothing_is_a_breach(): void
    {
        $rule = $this->ruleInForce(
            'fixture.staff',
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 10]],
            ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        );
        // Nobody recorded the staff, so only an authority's own decision can confirm the breach.
        $this->establishedBreach($rule, decidedIn: 'FIX-DECISION-1');
        $this->refusingPolicy($rule);

        $outcome = $this->attempt($this->staff());
        $decision = $outcome->governing();

        self::assertSame([1, 'warned', 'unknown'], [$this->ran, $outcome->effect, $decision?->finding]);
        self::assertStringContainsString('could not tell whether its rule applies', (string) $decision?->reason_en);
        self::assertSame(['staff'], $decision?->trace['governing_record']['missing'], 'the answer does not say what is missing');
        self::assertSame(0, AuditLog::query()->where('context->finding', 'violation')->count());
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function overAnAbsence(): array
    {
        return [
            'it goes ahead' => ['proceed', 1, 'warned'],
            'it asks for a person' => ['hold', 0, 'held'],
        ];
    }

    #[Test]
    #[DataProvider('overAnAbsence')]
    public function a_gap_in_the_file_never_refuses_even_under_a_policy_that_refuses(string $behaviour, int $ran, string $effect): void
    {
        $rule = $this->ruleInForce();
        $this->lateDutyWithNothingOnFile($rule);
        $this->refusingPolicy($rule, ['on_missing_evidence' => $behaviour]);

        $outcome = $this->attempt($this->staff());

        self::assertSame([$ran, $effect, 'evidence_missing'], [$this->ran, $outcome->effect, $outcome->governing()?->finding]);
        self::assertStringContainsString('not a breach', (string) $outcome->governing()?->reason_en);
    }

    #[Test]
    public function a_suspicion_is_held_where_a_breach_would_be_refused(): void
    {
        $rule = $this->ruleInForce();
        $this->suspectedBreach($rule);
        $this->refusingPolicy($rule);

        self::assertSame(['held', 'suspected'], [$this->attempt($this->staff())->effect, $this->last()->finding]);
    }

    #[Test]
    public function what_the_assistant_suggested_stops_nobody(): void
    {
        $rule = $this->ruleInForce();
        $this->suspectedBreach($rule, provenance: 'ai_proposed');
        $this->refusingPolicy($rule);

        $outcome = $this->attempt($this->staff());

        self::assertSame([1, 'proceeded', 0], [$this->ran, $outcome->effect, $this->decisions()]);
    }

    // ------------------------------------------------------------------ when something is not working

    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function behaviours(): array
    {
        return ['go ahead' => ['proceed', 1, 'warned'], 'hold' => ['hold', 0, 'held'], 'refuse' => ['block', 0, 'blocked']];
    }

    #[Test]
    #[DataProvider('behaviours')]
    public function when_the_registers_cannot_be_read_the_policy_does_what_it_said_it_would(string $behaviour, int $ran, string $effect): void
    {
        $this->refusingPolicy($this->ruleInForce(), ['on_outage' => $behaviour]);
        $this->breakTheRegisters();

        $outcome = $this->attempt($this->staff());

        self::assertSame([$ran, $effect, 'engine_unavailable'], [$this->ran, $outcome->effect, $outcome->governing()?->finding]);
    }

    #[Test]
    #[DataProvider('behaviours')]
    public function when_the_rule_can_no_longer_be_relied_on_the_policy_does_what_it_said_it_would(string $behaviour, int $ran, string $effect): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->refusingPolicy($rule, ['on_stale_rule' => $behaviour]);
        LegalSource::query()->whereIn('id', $rule->sourceVersions()->pluck('legal_source_id'))->update(['monitoring_state' => 'unreachable']);

        $outcome = $this->attempt($this->staff());

        self::assertSame([$ran, $effect, 'rule_stale'], [$this->ran, $outcome->effect, $outcome->governing()?->finding]);
    }

    #[Test]
    #[DataProvider('behaviours')]
    public function when_the_accounts_stop_arriving_the_policy_does_what_it_said_it_would(string $behaviour, int $ran, string $effect): void
    {
        $this->refusingPolicy($this->ruleInForce(), ['on_integration_unavailable' => $behaviour]);
        $asked = [];
        $signal = new IntegrationSignal(static function (array $companies) use (&$asked): string {
            $asked[] = $companies;

            return 'accounts_are_failing_to_arrive';
        });
        $this->app->instance(IntegrationSignal::class, $signal);

        $outcome = $this->attempt($this->staff());

        self::assertSame([$ran, $effect, 'integration_unavailable'], [$this->ran, $outcome->effect, $outcome->governing()?->finding]);
        self::assertSame([[$this->company->id]], $asked);
    }

    #[Test]
    public function an_outage_under_advice_or_under_nothing_stops_nobody(): void
    {
        $this->breakTheRegisters();
        self::assertSame('proceeded', $this->attempt($this->staff())->effect);
        self::assertStringContainsString('went ahead unchecked', $this->last()->reason_en);

        $this->app->bind(ReadsFindings::class, FindingReader::class);
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'warn']));
        $this->breakTheRegisters();
        self::assertSame('warned', $this->attempt($this->staff())->effect);
        self::assertSame(2, $this->ran);
    }

    // ------------------------------------------------------------------ ways through

    #[Test]
    public function an_override_lets_one_person_through_until_it_ends(): void
    {
        [$actor, $blocked] = $this->somebodyBlocked();
        $until = CarbonImmutable::now()->addHours(4);

        [$release, $problems] = $this->desk()->override($blocked, $this->actAs($this->officer()), 'The auditor is waiting for this file today.', $until);
        self::assertSame([], $problems);
        self::assertSame([$actor->id, $this->officer()->id], [$release?->granted_to, $release?->granted_by]);

        self::assertSame('released', $this->attempt($actor)->effect);
        self::assertSame('released', $this->attempt($actor)->effect);
        self::assertSame('blocked', $this->attempt($this->staff())->effect, 'an override for one person let another through');
        self::assertSame('blocked', $this->attempt($actor, 'customer_balances')->effect, 'an override for one report covered another');
        self::assertSame(2, $this->ran);

        $this->travelTo($until->addSecond());
        self::assertSame('blocked', $this->attempt($actor)->effect, 'the override went on after its end');
    }

    #[Test]
    public function an_override_needs_a_reason_an_end_and_somebody_else(): void
    {
        [$actor, $blocked] = $this->somebodyBlocked([Permissions::LEGAL_APPROVE_ACTIONS]);
        $soon = CarbonImmutable::now()->addHour();
        $reason = 'The auditor is waiting for this file today.';

        foreach ([
            [$this->officer(), 'ok', $soon, 'reason_is_too_short'],
            [$this->officer(), $reason, CarbonImmutable::now()->subMinute(), 'expiry_is_past'],
            [$this->officer(), $reason, CarbonImmutable::now()->addDays(400), 'expiry_is_too_far'],
            [$actor, $reason, $soon, 'needs_a_second_person'],
        ] as [$by, $why, $until, $problem]) {
            [$release, $problems] = $this->desk()->override($blocked, $this->actAs($by), $why, $until);
            self::assertNull($release);
            self::assertSame([$problem], $problems);
        }

        self::assertSame('blocked', $this->attempt($actor)->effect);
    }

    #[Test]
    public function a_correction_reverses_the_decision_for_everybody_and_leaves_it_where_it_is(): void
    {
        [$actor, $blocked] = $this->somebodyBlocked();
        $before = $blocked->fresh()?->getAttributes();

        [$release, $problems, $task] = $this->desk()->correct($blocked, $this->actAs($this->officer()), 'The papers were on file under the old name.');

        self::assertSame([], $problems);
        self::assertSame('correction', $release?->kind);
        self::assertSame($before, $blocked->fresh()?->getAttributes(), 'the original decision was changed');
        self::assertSame([Task::GUARDRAIL_REMEDIATION, $this->entity->id, 'open'], [$task?->kind, $task?->legal_entity_id, $task?->state]);
        self::assertSame($blocked->id, $task?->subject_id);

        self::assertSame('released', $this->attempt($actor)->effect);
        self::assertSame('released', $this->attempt($this->staff())->effect);
        self::assertSame(2, $this->ran);
    }

    #[Test]
    public function an_emergency_release_works_while_the_check_does_not(): void
    {
        $this->refusingPolicy($this->ruleInForce(), ['on_outage' => 'block']);
        $this->breakTheRegisters();
        $actor = $this->staff();
        $blocked = $this->attempt($actor)->governing();

        [$release, $problems] = $this->desk()->releaseInAnEmergency($blocked, $this->actAs($this->officer()), 'Read by hand against the paper register.', CarbonImmutable::now()->addHours(2));

        self::assertSame([], $problems);
        self::assertSame('engine_unavailable', $release?->basis);
        self::assertSame('released', $this->attempt($actor)->effect);
        self::assertSame(1, $this->ran);

        $row = AuditLog::query()->where('action', 'legal.guardrail.emergency_release')->sole();
        self::assertSame([$this->officer()->id, 'engine_unavailable', $this->company->id], [$row->user_id, $row->context['basis'], $row->company_id]);

        // The check comes back and the policy speaks for itself again.
        $this->app->bind(ReadsFindings::class, FindingReader::class);
        $this->establishedBreach(LegalRuleVersion::query()->findOrFail($blocked->trace['policy']['legal_rule_version_id']));
        self::assertSame('blocked', $this->attempt($actor)->effect);
    }

    #[Test]
    public function an_emergency_is_not_a_way_round_a_check_that_was_made(): void
    {
        [, $blocked] = $this->somebodyBlocked();

        [$release, $problems] = $this->desk()->releaseInAnEmergency($blocked, $this->actAs($this->officer()), 'It is urgent and nobody is here.', CarbonImmutable::now()->addHour());

        self::assertNull($release);
        self::assertSame(['the_check_was_made'], $problems);
    }

    #[Test]
    public function a_release_taken_back_stops_on_the_next_attempt(): void
    {
        [$actor, $blocked] = $this->somebodyBlocked();
        [$release] = $this->desk()->override($blocked, $this->actAs($this->officer()), 'The auditor is waiting for this file today.', CarbonImmutable::now()->addDay());
        self::assertSame('released', $this->attempt($actor)->effect);

        [$revoked, $problems] = $this->desk()->revoke($release, $this->actAs($this->officer()), 'The auditor no longer needs it.');
        self::assertSame([], $problems);
        self::assertNotNull($revoked?->revoked_at);
        self::assertSame('blocked', $this->attempt($actor)->effect);
        self::assertSame(['release_has_ended'], $this->desk()->revoke($release, $this->officer(), 'The auditor no longer needs it.')[1]);
    }

    #[Test]
    public function a_change_of_policy_ends_the_releases_given_under_the_old_one(): void
    {
        [$actor, $blocked] = $this->somebodyBlocked();
        $this->desk()->override($blocked, $this->actAs($this->officer()), 'The auditor is waiting for this file today.', CarbonImmutable::now()->addDay());

        $version = $blocked->policyVersion()->first();
        /** @var LegalGuardrailPolicy $policy */
        $policy = $version?->policy()->first();
        [$next] = app(PolicyRegistry::class)->revise($policy, self::says('enforcement', ['title' => 'Export control, second wording']), $this->actAs($this->owner));
        $this->putInForce($next);

        self::assertSame('blocked', $this->attempt($actor)->effect);
        // And the first decision still says which words it was made under.
        self::assertSame(['Export control', 1], [$blocked->fresh()?->trace['policy']['title'], $blocked->fresh()?->trace['policy']['version_number']]);
        self::assertSame($version?->id, $blocked->fresh()?->legal_guardrail_policy_version_id);
    }

    #[Test]
    public function a_hold_nobody_answers_is_escalated_once(): void
    {
        $this->holdingPolicy();
        $held = $this->attempt($this->staff())->governing();
        $this->actAs($this->officer());

        [$task, $problems] = $this->desk()->escalate($held);
        self::assertSame([], $problems);
        self::assertSame(Task::GUARDRAIL_ESCALATION, $task?->kind);

        [$again] = $this->desk()->escalate($held);
        self::assertSame($task?->id, $again?->id);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.guardrail.escalated')->count());

        $this->approveAs($this->officer(), (int) Approval::query()->forSubject(LegalGuardrailDecision::SUBJECT_TYPE, (int) $held?->id)->value('id'));
        self::assertSame(['decision_was_answered'], $this->desk()->escalate($held)[1]);
    }

    #[Test]
    public function a_decision_is_history_to_the_model_and_to_the_database(): void
    {
        [, $blocked] = $this->somebodyBlocked();

        try {
            $blocked->forceFill(['effect' => 'proceeded'])->save();
            self::fail('a decision was rewritten through the model');
        } catch (LogicException) {
            self::assertSame('blocked', $blocked->fresh()?->effect);
        }

        $this->expectExceptionMessageMatches('/never edited/');
        DB::table('legal_guardrail_decisions')->where('id', $blocked->id)->update(['reason_en' => 'Nothing to see']);
    }

    #[Test]
    public function a_policy_governs_somebody_who_may_not_read_it(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->refusingPolicy($rule);

        // No legal permission at all: the person who exports reports for a living.
        $clerk = $this->userWith([Permissions::REPORTS_EXPORT], [$this->company->id]);

        self::assertSame('blocked', $this->attempt($clerk)->effect);
        self::assertSame(0, $this->ran);
    }

    // ------------------------------------------------------------------ helpers

    private function attempt(User $actor, string $report = 'sales_summary', array $request = ['format' => 'csv']): GuardrailOutcome
    {
        $this->actAs($actor);
        [$outcome] = $this->guardrails()->run($this->exportBy($actor, $report, $request), $this->operation());

        return $outcome;
    }

    private function operation(): \Closure
    {
        return function (): string {
            $this->ran++;

            return 'done';
        };
    }

    private function holdingPolicy(?LegalRuleVersion $rule = null): void
    {
        $this->establishedBreach($rule ?? $this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval'));
    }

    /** @param array<string, mixed> $over */
    private function refusingPolicy(LegalRuleVersion $rule, array $over = []): void
    {
        $this->policyInForce($this->about(over: ['legal_rule_version_id' => $rule->id]), self::says('enforcement', $over));
    }

    /** @return array{0: User, 1: LegalGuardrailDecision} */
    private function somebodyBlocked(array $permissions = []): array
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->refusingPolicy($rule);
        $actor = $this->staff($permissions);
        $decision = $this->attempt($actor)->governing();
        self::assertSame('blocked', $decision?->effect);

        /** @var LegalGuardrailDecision $decision */
        return [$actor, $decision];
    }

    private function breakTheRegisters(): void
    {
        $this->app->bind(ReadsFindings::class, static fn (): ReadsFindings => new class implements ReadsFindings
        {
            public function about(int $legalEntityId, CarbonImmutable $asOf): EntityStanding
            {
                throw new RuntimeException('the registers are down');
            }
        });
    }

    private function lateDutyWithNothingOnFile(LegalRuleVersion $rule): void
    {
        LegalObligation::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id,
            'jurisdiction_id' => $this->country->id,
            'legal_rule_id' => $rule->legal_rule_id,
            'determined_rule_version_id' => $rule->id,
            'obligation_key' => 'fixture.records', 'topic' => 'value_added_tax',
            'recurrence' => 'annual', 'period_key' => '2025', 'origin' => 'derived',
            'applicability' => 'yes', 'compliance_status' => 'pending', 'lifecycle_state' => 'assigned',
            'determined_at' => now(),
            'due_on' => now()->subDays(10)->toDateString(), 'due_basis' => 'fixture', 'due_timezone' => 'UTC',
            'due_rule_version_id' => $rule->id,
        ]);
    }

    private function desk(): DecisionDesk
    {
        return app(DecisionDesk::class);
    }

    private function last(): LegalGuardrailDecision
    {
        return LegalGuardrailDecision::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function decisions(): int
    {
        return LegalGuardrailDecision::query()->withoutGlobalScopes()->count();
    }

    private function waitingApprovals(): int
    {
        return Approval::query()->withoutGlobalScopes()->where('operation', 'legal.guardrail.release')->where('status', 'pending')->count();
    }
}
