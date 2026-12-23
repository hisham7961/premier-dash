<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Jobs\CheckLegalSource;
use App\Jobs\EvaluateLegalObligations;
use App\Jobs\ReevaluateLegalEntity;
use App\Models\AuditLog;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalRestatement;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceCheck;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * What happens to what an entity owes when a rule, a source or a fact behind it moves: it is worked
 * out again once, the account of it is kept, and nothing already filed is rewritten.
 */
final class ReEvaluationTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;
    use SupersedesAnApprovedRule;
    use WatchesALegalSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
    }

    private function pass(LegalRuleVersion $version, ?string $slot = null): ?LegalMonitoringRun
    {
        app()->call([new ReevaluateLegalEntity($this->entity()->id, LegalMonitoringRun::BY_RULE, $slot ?? 'rule:'.$version->id, (int) $version->id), 'handle']);

        return LegalMonitoringRun::query()->withoutLegalEntityScope()->where('slot', $slot ?? 'rule:'.$version->id)->first();
    }

    private function returnsAreDue(): LegalRuleVersion
    {
        $rule = $this->approvedRule(
            $this->jurisdiction(), RuleOutcome::FILING_REQUIREMENT, ['form' => 'VAT-201', 'frequency' => 'quarter'],
            key: 'vat.return', expression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]], inputs: self::inputsFor(['compare' => ['input' => 'staff']]),
        );
        $this->entity();
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        return $rule;
    }

    private function reader(?LegalEntity $entity = null): User
    {
        $this->seedPermissions();
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => ($entity ?? $this->entity())->id]);

        return $reader;
    }

    #[Test]
    public function a_rule_put_in_force_is_worked_through_once_and_what_moved_is_on_record(): void
    {
        $rule = $this->returnsAreDue();
        $run = $this->pass($rule);

        self::assertSame(LegalMonitoringRun::FINISHED, $run?->state);
        $duties = $this->obligations()->pluck('id')->all();
        self::assertNotSame([], $duties);
        self::assertEqualsCanonicalizing($duties, array_column($run->touched, 'id'));
        self::assertSame(count($duties), $run->found);
        $evaluations = LegalObligationEvaluation::query()->withoutLegalEntityScope()->count();

        // The same event delivered twice is answered once.
        $this->pass($rule);
        self::assertSame(1, LegalMonitoringRun::query()->withoutLegalEntityScope()->count());
        self::assertSame($evaluations, LegalObligationEvaluation::query()->withoutLegalEntityScope()->count());

        // And another event that changes nothing says that it changed nothing.
        $quiet = $this->pass($rule, 'asked-again');
        self::assertSame(0, $quiet?->found);
        self::assertSame([], $quiet->touched);
    }

    #[Test]
    public function putting_a_rule_in_force_asks_about_every_entity_under_it_and_no_other(): void
    {
        Queue::fake();
        $rule = $this->returnsAreDue();
        LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Far Away Ltd', 'country_code' => 'KW']);
        $this->plannedEntity();

        $asked = app(ReEvaluation::class)->afterRule($rule, $this->approver());

        self::assertSame(1, $asked);
        Queue::assertPushed(ReevaluateLegalEntity::class, 1);
        Queue::assertPushed(ReevaluateLegalEntity::class, fn (ReevaluateLegalEntity $job): bool => $job->legalEntityId === (int) $this->entity()->id
            && $job->ruleVersionId === (int) $rule->id && $job->askedBy === (int) $this->approver()->id);
    }

    #[Test]
    public function a_dated_fact_written_over_http_has_its_entity_looked_at_again(): void
    {
        $this->returnsAreDue();
        $manager = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
        UserLegalEntityAccess::query()->create(['user_id' => $manager->id, 'legal_entity_id' => $this->entity()->id]);

        $this->actingAs($manager)->postJson("/api/v1/legal/entities/{$this->entity()->id}/facts", [
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => ['count' => 9], 'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-12-01',
        ])->assertCreated();

        $run = LegalMonitoringRun::query()->withoutLegalEntityScope()->sole();
        self::assertSame(
            [(int) $this->entity()->id, LegalMonitoringRun::BY_FACT, LegalMonitoringRun::FINISHED, (int) $manager->id],
            [(int) $run->legal_entity_id, $run->cause, $run->state, (int) $run->asked_by],
        );
        self::assertSame($run->found, count($run->touched));
        self::assertEqualsCanonicalizing($this->obligations()->pluck('id')->all(), array_column($run->touched, 'id'));
    }

    #[Test]
    public function recording_the_days_off_of_a_place_works_out_again_only_the_dates_that_depend_on_them(): void
    {
        $place = $this->jurisdiction();
        $place->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $this->approvedRule($place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 1, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY], key: 'vat.return.due', publish: false);
        $filing = $this->approvedRule($place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'VAT-201', 'frequency' => 'quarter', 'dated_by' => 'vat.return.due'], key: 'vat.return');
        $this->entity();
        $this->pass($filing);
        $duty = $this->obligations()->sole();
        self::assertSame('2027-01-01', $duty->due_on?->toDateString());

        // It owes the same, and the version that dates it says nothing of days off.
        $other = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Fixed Dates Ltd', 'country_code' => $place->country_code, 'jurisdiction_id' => $place->id]);
        DB::table('legal_obligations')->insert(['legal_entity_id' => $other->id, 'due_rule_version_id' => $filing->id] + Arr::except($duty->getAttributes(), ['id']));

        Queue::fake();
        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $on = '/api/v1/legal/jurisdictions/'.$place->id;
        $this->actingAs($curator)->putJson($on.'/weekend', ['days' => [5, 6], 'source_reference' => 'Fixture decree'])->assertOk()->assertJsonPath('meta.entities_asked_again', 1);
        $this->actingAs($curator)->putJson($on.'/holidays/2027', [
            'is_complete' => true, 'source_reference' => 'Fixture decree', 'days' => [['on' => '2027-01-03', 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري']],
        ])->assertOk()->assertJsonPath('meta.entities_asked_again', 1);

        $asked = Queue::pushed(ReevaluateLegalEntity::class);
        self::assertSame([(int) $this->entity()->id], $asked->pluck('legalEntityId')->unique()->values()->all(), 'an entity whose dates no such rule moves is not asked about');
        self::assertCount(2, $asked->pluck('slot')->unique(), 'each recording is worked through, and neither stands in for the other');

        app()->call([$asked->last(), 'handle']);

        self::assertSame(['2027-01-04', '2027-01-01'], [$duty->refresh()->due_on?->toDateString(), $duty->due_moved_from?->toDateString()]);
        $run = LegalMonitoringRun::query()->withoutLegalEntityScope()->where('cause', LegalMonitoringRun::BY_DAYS_OFF)->sole();
        self::assertSame((int) $curator->id, (int) $run->asked_by);
    }

    #[Test]
    public function what_was_filed_under_the_earlier_version_is_left_alone_and_a_question_is_raised(): void
    {
        $old = $this->returnsAreDue();
        $this->pass($old);
        $filed = $this->obligations()->orderBy('id')->firstOrFail();
        DB::table('legal_obligations')->where('id', $filed->id)->update(['lifecycle_state' => LegalObligation::SUBMITTED]);
        $before = $filed->fresh()?->getAttributes();

        // A correction that reaches back over the period that was filed.
        $new = $this->supersedeApprovedRule($old, ['form' => 'VAT-201', 'frequency' => 'month'], effectiveFrom: '2026-01-01');
        $this->pass($new);

        $after = $filed->fresh()?->getAttributes();
        foreach (['determined_rule_version_id', 'period_start', 'period_end', 'due_on', 'compliance_status', 'lifecycle_state'] as $kept) {
            self::assertSame($before[$kept], $after[$kept], $kept);
        }

        $question = LegalRestatement::query()->withoutLegalEntityScope()->where('subject_id', $filed->id)->sole();
        self::assertSame([(int) $old->id, (int) $new->id], [(int) $question->was_under_version_id, (int) $question->now_under_version_id]);

        // Asked once, however often the rule is worked through.
        $this->pass($new, 'again');
        self::assertSame(1, LegalRestatement::query()->withoutLegalEntityScope()->where('subject_id', $filed->id)->count());

        $outsider = $this->reader(LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Another Ltd', 'country_code' => 'KW']));
        $this->actingAs($outsider)->getJson('/api/v1/legal/restatements')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($outsider)->postJson("/api/v1/legal/restatements/{$question->id}/answer", ['answer' => 'left_as_it_was', 'note' => 'x'])->assertNotFound();

        $reader = $this->reader();
        $this->actingAs($reader)->getJson('/api/v1/legal/restatements?state=open')->assertOk()
            ->assertJsonPath('data.0.was_under.id', (int) $old->id)->assertJsonPath('data.0.state.code', 'open')
            ->assertJsonPath('data.0.how.en', 'Handed in')
            ->assertJsonPath('data.0.link', "/legal/status/{$question->subject_id}?entity={$question->legal_entity_id}");

        // Narrowed to one place, it is of the law of that place and what lies in it.
        $here = (int) $old->rule?->pack?->jurisdiction_id;
        $elsewhere = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Another Place', 'name_ar' => 'مكان آخر',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->actingAs($reader)->getJson("/api/v1/legal/restatements?jurisdiction_id={$here}")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($reader)->getJson("/api/v1/legal/restatements?jurisdiction_id={$elsewhere->id}")->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($reader)->postJson("/api/v1/legal/restatements/{$question->id}/answer", ['answer' => 'to_be_corrected'])->assertStatus(422);
        $this->actingAs($reader)->postJson("/api/v1/legal/restatements/{$question->id}/answer", ['answer' => 'to_be_corrected', 'note' => 'The frequency differs.'])
            ->assertOk()->assertJsonPath('data.reviewed_by', $reader->name);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.restatement.answered')->count());
    }

    #[Test]
    public function a_pass_that_was_cut_off_is_on_record_as_unfinished_and_can_be_taken_up_again(): void
    {
        $rule = $this->returnsAreDue();
        $job = new ReevaluateLegalEntity($this->entity()->id, LegalMonitoringRun::BY_RULE, 'rule:'.$rule->id, (int) $rule->id);
        app(LegalEntityContext::class)->runUnscoped(fn () => LegalMonitoringRun::query()->create([
            'legal_entity_id' => $this->entity()->id, 'subject' => LegalMonitoringRun::RE_EVALUATION, 'slot' => 'rule:'.$rule->id,
            'cause' => LegalMonitoringRun::BY_RULE, 'state' => LegalMonitoringRun::RUNNING, 'started_at' => now(),
        ]));

        $job->failed(null);

        $seen = $this->actingAs($this->reader())->getJson('/api/v1/legal/monitoring/runs?state=failed')->assertOk()->assertJsonCount(1, 'data');
        $seen->assertJsonPath('data.0.why.code', 'it_did_not_finish');
        self::assertNotSame($seen->json('data.0.why.en'), $seen->json('data.0.why.ar'));

        self::assertSame(LegalMonitoringRun::FINISHED, $this->pass($rule)?->state);
    }

    #[Test]
    public function the_nightly_evaluation_leaves_a_record_of_itself_even_when_it_is_cut_off(): void
    {
        $this->returnsAreDue();
        $job = new EvaluateLegalObligations((int) $this->entity()->id, '2026-12-20');
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        $run = LegalMonitoringRun::query()->withoutLegalEntityScope()->sole();
        self::assertSame(['day:2026-12-20', LegalMonitoringRun::BY_SCHEDULE, LegalMonitoringRun::FINISHED], [$run->slot, $run->cause, $run->state]);

        DB::table('legal_monitoring_runs')->where('id', $run->id)->update(['state' => 'running', 'finished_at' => null]);
        $job->failed(null);
        self::assertSame(LegalMonitoringRun::FAILED, $run->fresh()?->state);
    }

    #[Test]
    public function a_look_at_a_source_that_was_cut_off_counts_as_one_that_did_not_complete(): void
    {
        $this->allowTheNetwork();
        $source = $this->watchedSource();

        (new CheckLegalSource((int) $source->id))->failed(null);

        self::assertSame('did_not_complete', LegalSourceCheck::query()->where('legal_source_id', $source->id)->sole()->outcome);
        self::assertSame(1, (int) $source->fresh()?->consecutive_failures);
        self::assertSame('did_not_complete', $source->fresh()?->last_failure_reason);
    }

    #[Test]
    public function taking_a_pack_back_has_every_entity_under_it_looked_at_again(): void
    {
        Queue::fake();
        $this->returnsAreDue();
        /** @var CountryPackVersion $published */
        $published = CountryPackVersion::query()->where('status', CountryPackVersion::ACTIVE)->sole();
        $approver = $this->approver();
        $token = $approver->createToken('Test device', ['*']);
        $token->accessToken->forceFill(['reauth_confirmed_at' => now()])->save();

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/legal/packs/'.CountryPack::query()->sole()->id.'/versions/'.$published->id.'/withdraw', ['reason' => 'The source was misread.'])
            ->assertOk()->assertJsonPath('meta.entities_to_look_at_again', 1);

        Queue::assertPushed(ReevaluateLegalEntity::class, fn (ReevaluateLegalEntity $job): bool => $job->slot === 'pack:'.$published->id.':withdrawn');
    }
}
