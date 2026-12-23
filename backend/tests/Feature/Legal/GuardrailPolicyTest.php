<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailMode;
use App\Domain\Legal\Guardrails\PolicyDefinition;
use App\Domain\Legal\Guardrails\PolicyReader;
use App\Domain\Legal\Guardrails\PolicyRegistry;
use App\Domain\Legal\Guardrails\RuleStanding;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;

/**
 * A policy is written, waits, is approved word for word and only then governs.
 *
 * What is tested hardest is the last step up: what may turn a refusal on, who has to agree, and
 * everything that could take one off by the back door.
 */
final class GuardrailPolicyTest extends TestCase
{
    use GuardrailWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();
    }

    #[Test]
    public function a_new_installation_refuses_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);

        self::assertSame(0, LegalGuardrailPolicy::query()->withoutGlobalScopes()->count());
        self::assertSame(0, LegalGuardrailPolicyVersion::query()->withoutGlobalScopes()->count());

        // And a version written with no mode at all advises. Both halves: the model and the column.
        self::assertSame('advisory', (new LegalGuardrailPolicyVersion)->mode);
        self::assertSame("'advisory'::character varying", DB::table('information_schema.columns')
            ->where('table_name', 'legal_guardrail_policy_versions')->where('column_name', 'mode')->value('column_default'));
    }

    #[Test]
    public function there_are_exactly_three_modes(): void
    {
        self::assertSame(['advisory', 'approval', 'enforcement'], LegalGuardrailPolicyVersion::MODES);
        self::assertSame(LegalGuardrailPolicyVersion::MODES, GuardrailMode::ALL);

        $constraint = (string) DB::table('pg_constraint')
            ->where('conname', 'legal_guardrail_versions_mode_known')
            ->selectRaw('pg_get_constraintdef(oid) as definition')->value('definition');

        preg_match_all("/'([a-z]+)'/", $constraint, $words);
        self::assertSame(GuardrailMode::ALL, $words[1]);
    }

    /** Every combination of the six questions a policy may leave open, each in every scope. */
    #[Test]
    public function one_policy_can_be_kept_for_every_combination_of_what_it_is_about(): void
    {
        $rule = $this->ruleInForce();

        $choices = [
            'operation' => 'export.produce',
            'violation_type' => 'incomplete_records',
            'activity_code' => 'FOOD-1',
            'severity' => 'high',
            'jurisdiction_id' => $this->country->id,
            'legal_rule_version_id' => $rule->id,
        ];
        $scopes = [
            ['scope_kind' => 'global'],
            ['scope_kind' => 'company', 'company_id' => $this->company->id],
            ['scope_kind' => 'legal_entity', 'legal_entity_id' => $this->entity->id],
        ];

        $kept = 0;

        foreach ($scopes as $scope) {
            for ($mask = 0; $mask < 2 ** count($choices); $mask++) {
                $about = $scope;

                foreach (array_keys($choices) as $bit => $column) {
                    if ($mask & (1 << $bit)) {
                        $about[$column] = $choices[$column];
                    }
                }

                self::assertSame([], PolicyDefinition::problems($about + array_fill_keys(array_keys($choices), null), self::says()));
                LegalGuardrailPolicy::query()->create($about);
                $kept++;
            }
        }

        self::assertSame(192, $kept);
        self::assertSame(192, LegalGuardrailPolicy::query()->withoutGlobalScopes()->count());

        // A second one about exactly the same thing would be two answers to one question.
        $this->expectException(QueryException::class);
        LegalGuardrailPolicy::query()->create($scopes[2]);
    }

    #[Test]
    public function a_change_waits_until_somebody_has_agreed_to_these_exact_words(): void
    {
        $owner = $this->actAs($this->owner);

        [$version, $problems] = $this->registry()->propose($this->about(), self::says('advisory', ['advice' => 'warn']), $owner);

        self::assertSame([], $problems);
        self::assertSame('proposed', $version?->state);
        self::assertSame([], $this->inForce(), 'a policy nobody approved was already governing');
        self::assertSame(['not_approved'], $this->registry()->putInForce($version, $owner)[1]);

        $approval = $this->approvalOf($version);
        self::assertSame(ApprovalOperation::POLICY_CHANGE, $approval->operation);
        self::assertSame('Export control', $approval->payload['says']['title']);

        $live = $this->putInForce($version);

        self::assertSame('live', $live->state);
        self::assertSame($approval->payload_digest, $live->approved_digest);
        self::assertSame(['warn'], array_column($this->inForce(), 'posture'));
        self::assertNotNull($this->approvalOf($live)->consumed_at, 'the approval can be spent again');
    }

    #[Test]
    public function the_words_in_force_are_the_words_that_were_approved_even_for_the_database(): void
    {
        $live = $this->policyInForce($this->about(), self::says());

        foreach ([
            ['mode' => 'enforcement'],
            ['on_missing_evidence' => 'hold'],
            ['title' => 'Something gentler'],
            ['approved_digest' => str_repeat('a', 64)],
        ] as $edit) {
            try {
                DB::transaction(fn () => DB::table('legal_guardrail_policy_versions')->where('id', $live->id)->update($edit));
                self::fail('the database let a version in force be rewritten: '.json_encode($edit));
            } catch (QueryException $refused) {
                self::assertStringContainsString('guardrail', $refused->getMessage());
            }
        }
    }

    #[Test]
    public function turning_a_refusal_on_needs_a_rule_that_somebody_approved(): void
    {
        $this->actAs($this->owner);

        $draft = $this->approvedRule($this->country, RuleOutcome::RECORD_KEEPING, ['years' => 1],
            key: 'draft.records', packCode: 'XA.draft', topic: 'penalties', activate: false);

        $proposed = $this->ruleInForce('model.records');
        $this->asTheAssistantsReading($proposed);

        $unofficial = $this->ruleInForce('forum.records');
        LegalSource::query()->whereIn('id', $unofficial->sourceVersions()->pluck('legal_source_id'))->update(['trust_tier' => 'secondary']);

        $this->actAs($this->owner);

        foreach ([
            [null, 'refusing_needs_a_rule_version'],
            [$draft, 'rule_version_is_not_approved'],
            [$proposed, 'rule_version_is_the_assistants_reading'],
            [$unofficial, 'rule_version_cites_no_official_source'],
        ] as [$rule, $reason]) {
            [$version, $problems] = $this->registry()->propose(
                $this->about(over: ['legal_rule_version_id' => $rule?->id]), self::says('enforcement'), $this->owner,
            );

            self::assertNull($version);
            self::assertContains($reason, $problems);
        }

        self::assertSame(0, LegalGuardrailPolicy::query()->withoutGlobalScopes()->count(), 'a refused policy left something behind');

        [$version, $problems] = $this->registry()->propose(
            $this->about(over: ['legal_rule_version_id' => $this->ruleInForce()->id]), self::says('enforcement'), $this->actAs($this->owner),
        );

        self::assertSame([], $problems);
        self::assertSame(ApprovalOperation::ENFORCEMENT_ACTIVATE, $this->approvalOf($version)->operation);
        self::assertSame([], $this->inForce(), 'a refusal started before anybody approved it');

        $this->putInForce($version);
        self::assertSame(['block'], array_column($this->inForce(), 'posture'));
    }

    #[Test]
    public function a_rule_that_goes_stale_while_the_approval_waits_stops_the_activation(): void
    {
        $rule = $this->ruleInForce();
        [$version] = $this->registry()->propose(
            $this->about(over: ['legal_rule_version_id' => $rule->id]), self::says('enforcement'), $this->actAs($this->owner),
        );
        $this->approveAs($this->officer(), (int) $version?->approval_id);

        LegalSource::query()->whereIn('id', $rule->sourceVersions()->pluck('legal_source_id'))->update(['monitoring_state' => 'withdrawn']);

        [$live, $problems] = $this->registry()->putInForce($version->fresh(), $this->actAs($this->owner));

        self::assertNull($live);
        self::assertSame([RuleStanding::SOURCE_GONE], $problems);
        self::assertSame([], $this->inForce());
    }

    #[Test]
    public function the_owner_has_to_be_one_of_the_people_who_turn_a_refusal_on(): void
    {
        $manager = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS,
        ], [$this->company->id, $this->otherCompany->id]);

        $about = $this->about(over: ['legal_rule_version_id' => $this->ruleInForce()->id]);

        [$version, $problems] = $this->registry()->propose($about, self::says('enforcement'), $this->actAs($manager));
        self::assertSame([], $problems);

        $this->approveAs($this->officer(), (int) $version?->approval_id);

        [$live, $problems] = $this->registry()->putInForce($version->fresh(), $this->actAs($manager));
        self::assertNull($live);
        self::assertSame(['needs_the_owner'], $problems);
        self::assertSame([], $this->inForce());

        [$live, $problems] = $this->registry()->putInForce($version->fresh(), $this->actAs($this->owner));
        self::assertSame([], $problems);
        self::assertTrue($live?->isLive());
    }

    #[Test]
    public function whoever_asks_for_a_refusal_cannot_be_the_one_who_approves_it(): void
    {
        [$version] = $this->registry()->propose(
            $this->about(over: ['legal_rule_version_id' => $this->ruleInForce()->id]), self::says('enforcement'), $this->actAs($this->owner),
        );
        $approval = $this->approvalOf($version);

        [$decided, $problems] = app(ApprovalGate::class)
            ->approve((int) $approval->id, $this->owner, $approval->payload_digest, null, 'owner');

        self::assertNull($decided);
        self::assertSame(['needs_a_second_person'], $problems);
    }

    /** The three ways of taking a refusal off, none of which one person may do alone. */
    #[Test]
    public function taking_a_refusal_off_costs_what_putting_it_on_cost(): void
    {
        $live = $this->policyInForce(
            $this->about(over: ['legal_rule_version_id' => $this->ruleInForce()->id]), self::says('enforcement'),
        );
        /** @var LegalGuardrailPolicy $policy */
        $policy = $live->policy()->first();
        $this->actAs($this->owner);

        [$softer] = $this->registry()->revise($policy, self::says(), $this->owner);
        self::assertSame(ApprovalOperation::ENFORCEMENT_ACTIVATE, $this->approvalOf($softer)->operation);

        [$end] = $this->registry()->end($policy, 'It is no longer needed here.', $this->owner);
        self::assertSame(ApprovalOperation::ENFORCEMENT_ACTIVATE, $this->approvalOf($end)->operation);
        self::assertSame('superseded', $this->approvalOf($softer)->status, 'two changes to one policy were waiting at once');

        // A gentler policy closer in would speak first, which is the same thing done quietly.
        [$closer] = $this->registry()->propose(
            ['scope_kind' => 'company', 'company_id' => $this->company->id, 'operation' => 'export.produce'],
            self::says(), $this->owner,
        );
        $asked = $this->approvalOf($closer);
        self::assertSame(ApprovalOperation::ENFORCEMENT_ACTIVATE, $asked->operation);
        self::assertSame([$policy->id], array_column($asked->payload['speaks_before'], 'policy_id'), 'whoever approves it is not told');

        self::assertSame(['block'], array_column($this->inForce(), 'posture'), 'the refusal stopped before anybody agreed');
    }

    #[Test]
    public function a_gentler_policy_elsewhere_takes_nothing_off(): void
    {
        $this->policyInForce(
            $this->about(over: ['legal_rule_version_id' => $this->ruleInForce()->id]), self::says('enforcement'),
        );
        $this->actAs($this->owner);

        [$elsewhere] = $this->registry()->propose(
            ['scope_kind' => 'company', 'company_id' => $this->otherCompany->id, 'operation' => 'export.produce'],
            self::says(), $this->owner,
        );
        [$otherOperation] = $this->registry()->propose(
            ['scope_kind' => 'company', 'company_id' => $this->company->id, 'operation' => 'closing.advance'],
            self::says(), $this->owner,
        );

        foreach ([$elsewhere, $otherOperation] as $version) {
            self::assertSame(ApprovalOperation::POLICY_CHANGE, $this->approvalOf($version)->operation);
        }
    }

    #[Test]
    public function going_back_writes_a_new_version_and_the_old_ones_stay_as_they_were(): void
    {
        $first = $this->policyInForce($this->about(), self::says('advisory', ['title' => 'First wording']));
        /** @var LegalGuardrailPolicy $policy */
        $policy = $first->policy()->first();

        [$second] = $this->registry()->revise($policy, self::says('approval', ['title' => 'Second wording']), $this->actAs($this->owner));
        $second = $this->putInForce($second);

        [$third, $problems] = $this->registry()->restore($policy, $first->fresh(), $this->actAs($this->owner), 'The second was too strict.');
        self::assertSame([], $problems);
        self::assertSame(['hold'], array_column($this->inForce(), 'posture'), 'going back happened before it was approved');

        $third = $this->putInForce($third);

        self::assertSame([3, 'First wording', 'advisory', $first->id], [$third->version_number, $third->title, $third->mode, $third->restores_version_id]);
        self::assertSame('superseded', $second->fresh()?->state);
        self::assertSame('Second wording', $second->fresh()?->title);
        self::assertSame('superseded', $first->fresh()?->state);
        self::assertSame(['observe'], array_column($this->inForce(), 'posture'));
    }

    #[Test]
    public function an_approval_does_not_survive_another_version_coming_into_force_first(): void
    {
        $live = $this->policyInForce($this->about(), self::says());
        /** @var LegalGuardrailPolicy $policy */
        $policy = $live->policy()->first();

        [$slow] = $this->registry()->revise($policy, self::says('advisory', ['advice' => 'warn']), $this->actAs($this->owner));
        $this->approveAs($this->officer(), (int) $slow?->approval_id);

        [$fast] = $this->registry()->revise($policy, self::says('approval'), $this->actAs($this->owner));
        $this->putInForce($fast);

        [$applied, $problems] = $this->registry()->putInForce($slow->fresh(), $this->actAs($this->owner));

        self::assertNull($applied);
        self::assertSame(['digest_mismatch'], $problems);
        self::assertSame(['hold'], array_column($this->inForce(), 'posture'));
    }

    #[Test]
    public function an_ended_policy_stops_speaking_and_keeps_its_history(): void
    {
        $live = $this->policyInForce($this->about(), self::says('approval'));
        /** @var LegalGuardrailPolicy $policy */
        $policy = $live->policy()->first();

        [$end] = $this->registry()->end($policy, 'It is no longer needed here.', $this->actAs($this->owner));
        self::assertSame(['hold'], array_column($this->inForce(), 'posture'));

        $this->putInForce($end);

        self::assertSame([], $this->inForce());
        self::assertSame(2, $policy->versions()->count());
        self::assertSame(['policy_is_not_in_force'], $this->registry()->end($policy, 'Again, for no reason.', $this->owner)[1]);
    }

    #[Test]
    public function a_policy_in_an_older_vocabulary_does_not_run_and_says_why(): void
    {
        $live = $this->policyInForce($this->about(), self::says('approval'));

        DB::statement('ALTER TABLE legal_guardrail_policy_versions DISABLE TRIGGER USER');
        DB::table('legal_guardrail_policy_versions')->where('id', $live->id)->update(['definition_version' => PolicyDefinition::VERSION - 1]);
        DB::statement('ALTER TABLE legal_guardrail_policy_versions ENABLE TRIGGER USER');

        $read = app(PolicyReader::class)->inForce([$this->company->id], [$this->entity->id]);

        self::assertSame([], $read['live']);
        self::assertSame([PolicyDefinition::OLDER_VOCABULARY], array_column($read['unrunnable'], 'reason'));

        /** @var LegalGuardrailPolicy $policy */
        $policy = $live->policy()->first();
        self::assertSame([PolicyDefinition::OLDER_VOCABULARY], $this->registry()->restore($policy, $live->fresh(), $this->owner)[1]);
    }

    public static function refusedOperations(): array
    {
        return [
            'an accounting posting' => ['odoo.invoice_post', 'operation_is_outside_this_platform'],
            'a sale' => ['sale.confirm', 'operation_is_outside_this_platform'],
            'a payment' => ['payment.release', 'operation_is_outside_this_platform'],
            'a filing with an authority' => ['filing.submit', 'operation_is_outside_this_platform'],
            'a call to somebody else\'s server' => ['webhook.send', 'operation_is_outside_this_platform'],
            'something nobody listed' => ['report.delete', 'operation_is_not_one_a_guardrail_may_cover'],
        ];
    }

    #[Test]
    #[DataProvider('refusedOperations')]
    public function a_policy_about_somebody_elses_system_is_refused_by_name(string $operation, string $reason): void
    {
        [$version, $problems] = $this->registry()->propose($this->about($operation), self::says(), $this->actAs($this->owner));

        self::assertNull($version);
        self::assertSame([$reason], $problems);
        self::assertFalse(GuardedOperation::exists($operation));
    }

    /** One line per thing a policy may not leave out or may not say. */
    public static function incomplete(): array
    {
        return [
            'nothing said about an outage' => [['on_outage' => null], 'missing:on_outage'],
            'nothing said about a stale rule' => [['on_stale_rule' => null], 'missing:on_stale_rule'],
            'nothing said about stopped accounts' => [['on_integration_unavailable' => null], 'missing:on_integration_unavailable'],
            'nothing said about missing evidence' => [['on_missing_evidence' => null], 'missing:on_missing_evidence'],
            'refusing over an absence' => [['mode' => 'enforcement', 'on_missing_evidence' => 'block'], 'an_absence_never_refuses'],
            'advice that holds in an outage' => [['on_outage' => 'hold'], 'firmer_than_the_mode:on_outage'],
            'a hold that refuses in an outage' => [['mode' => 'approval', 'on_outage' => 'block'], 'firmer_than_the_mode:on_outage'],
            'refusing every time' => [['mode' => 'enforcement', 'trigger' => 'every_time'], 'refusing_needs_a_finding'],
            'an unknown mode' => [['mode' => 'strict'], 'unknown:mode'],
            'no Arabic title' => [['title_ar' => ' '], 'missing:title_ar'],
            'no reason for the policy' => [['rationale' => ''], 'missing:rationale'],
            'an escalation nobody would see' => [['escalate_after_hours' => 5000], 'unknown:escalate_after_hours'],
        ];
    }

    #[Test]
    #[DataProvider('incomplete')]
    public function a_policy_says_everything_it_has_to_and_nothing_it_may_not(array $over, string $reason): void
    {
        [$version, $problems] = $this->registry()->propose($this->about(), $over + self::says(), $this->actAs($this->owner));

        self::assertNull($version);
        self::assertContains($reason, $problems);
    }

    #[Test]
    public function a_policy_that_stops_names_the_operation_it_stops(): void
    {
        [, $problems] = $this->registry()->propose($this->about(over: ['operation' => null]), self::says('approval'), $this->actAs($this->owner));
        self::assertSame(['a_policy_that_stops_names_its_operation'], $problems);

        [$watching, $problems] = $this->registry()->propose($this->about(over: ['operation' => null]), self::says(), $this->owner);
        self::assertSame([], $problems);
        self::assertNotNull($watching);
    }

    #[Test]
    public function nobody_writes_a_policy_for_a_company_or_a_group_they_do_not_hold(): void
    {
        $manager = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);
        $this->actAs($manager);

        foreach ([
            [['scope_kind' => 'company', 'company_id' => $this->otherCompany->id], 'unknown:company'],
            [['scope_kind' => 'legal_entity', 'legal_entity_id' => $this->otherEntity->id], 'unknown:legal_entity'],
            [['scope_kind' => 'legal_entity', 'legal_entity_id' => 999999], 'unknown:legal_entity'],
            [['scope_kind' => 'global'], 'a_group_policy_needs_somebody_who_holds_every_company'],
        ] as [$about, $reason]) {
            [$version, $problems] = $this->registry()->propose($about + ['operation' => 'export.produce'], self::says(), $manager);
            self::assertNull($version);
            self::assertSame([$reason], $problems, 'the refusal says whether the record exists');
        }
    }

    #[Test]
    public function a_group_policy_is_approved_by_somebody_who_holds_every_company(): void
    {
        [$version] = $this->registry()->propose(['scope_kind' => 'global', 'operation' => 'export.produce'], self::says(), $this->actAs($this->owner));

        $oneCompany = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);
        $this->actAs($oneCompany);
        app(ApprovalGate::class)->approve((int) $version?->approval_id, $oneCompany, $this->approvalOf($version)->payload_digest);

        [$live, $problems] = $this->registry()->putInForce($version->fresh(), $this->actAs($this->owner));

        self::assertNull($live);
        self::assertSame(['approved_by_somebody_who_does_not_hold_every_company'], $problems);
    }

    #[Test]
    public function every_step_is_on_the_audit_trail_of_the_company_it_concerns(): void
    {
        $this->policyInForce($this->about(over: ['legal_rule_version_id' => $this->ruleInForce()->id]), self::says('enforcement'));

        $rows = AuditLog::query()->where('action', 'like', 'legal.guardrail.%')->orderBy('id')->get();

        self::assertSame(['legal.guardrail.policy_proposed', 'legal.guardrail.enforcement_activated'], $rows->pluck('action')->all());
        self::assertSame([$this->company->id, $this->company->id], $rows->pluck('company_id')->all());
        self::assertSame($this->officer()->id, $rows[1]->context['approved_by']);
        self::assertSame($this->entity->id, $rows[1]->context['legal_entity_id']);
    }

    private function registry(): PolicyRegistry
    {
        return app(PolicyRegistry::class);
    }

    /** @return list<array<string, mixed>> */
    private function inForce(): array
    {
        return array_map(
            static fn ($policy): array => ['policy_id' => $policy->policyId, 'posture' => $policy->posture()],
            app(PolicyReader::class)->inForce([$this->company->id], [$this->entity->id])['live'],
        );
    }

    private function approvalOf(?LegalGuardrailPolicyVersion $version): Approval
    {
        /** @var Approval $approval */
        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($version?->fresh()?->approval_id);

        return $approval;
    }

    /** A version the assistant suggested, whatever its status says. The schema keeps this from happening. */
    private function asTheAssistantsReading(LegalRuleVersion $version): void
    {
        DB::statement('ALTER TABLE legal_rule_versions DISABLE TRIGGER USER');
        $column = 'provenance';
        $constraints = DB::table('pg_constraint')
            ->whereRaw("conrelid = 'legal_rule_versions'::regclass and contype = 'c'")
            ->selectRaw('conname, pg_get_constraintdef(oid) as definition')->get()
            ->filter(static fn ($c): bool => str_contains((string) $c->definition, $column) && str_contains((string) $c->definition, 'ai_proposed') && str_contains((string) $c->definition, 'status'));

        foreach ($constraints as $constraint) {
            DB::statement('ALTER TABLE legal_rule_versions DROP CONSTRAINT "'.$constraint->conname.'"');
        }

        DB::table('legal_rule_versions')->where('id', $version->id)->update([$column => 'ai_proposed']);
        DB::statement('ALTER TABLE legal_rule_versions ENABLE TRIGGER USER');
    }
}
