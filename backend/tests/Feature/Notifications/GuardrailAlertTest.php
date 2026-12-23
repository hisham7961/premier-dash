<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Domain\Legal\Guardrails\PolicyRegistry;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Jobs\EscalateGuardrailHold;
use App\Models\Approval;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRisk;
use App\Models\Notification;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesARisk;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;

/**
 * Who hears that a guardrail spoke, and what they are told on a screen anybody may be holding.
 */
final class GuardrailAlertTest extends TestCase
{
    use ClosesARisk;
    use GuardrailWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 10, 0, 0, 'Asia/Kuwait'));
        $this->buildGuardrailWorld();
        $this->app->instance(IntegrationSignal::class, new IntegrationSignal);
        Storage::fake((string) config('premier.exports.disk', 'local'));

        // The first look at a fresh install announces nothing, so that its history is not news.
        $this->evaluate();
        $this->travel(1)->minutes();
    }

    #[Test]
    public function a_policy_that_advises_lets_the_operation_finish_and_tells_the_people_who_should_know(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'warn']));
        [$reader, $clerk, $elsewhere] = $this->people();

        $this->export($clerk)->assertCreated();
        self::assertSame(1, ReportExport::query()->where('status', ReportExport::COMPLETED)->count(), 'the operation finished');

        $this->evaluate();

        $told = Notification::query()->where('type', 'legal_guardrail')->get();
        self::assertContains((int) $reader->id, $told->pluck('user_id')->map(intval(...))->all());
        self::assertNotContains((int) $clerk->id, $told->pluck('user_id')->map(intval(...))->all(), 'the clerk may not open these pages');
        self::assertNotContains((int) $elsewhere->id, $told->pluck('user_id')->map(intval(...))->all(), 'nor is it another company\'s business');

        $mine = $told->firstWhere('user_id', $reader->id);
        self::assertSame('/legal/guardrails?entity='.$this->entity->id, $mine?->deep_link);
        self::assertStringContainsString('Producing a file from a report', (string) $mine?->body);
        self::assertStringContainsString('إخراج ملف من تقرير', (string) $mine?->body_ar);

        // Not whose, not which report, not which policy, not what was on record.
        $everything = json_encode($told->map(static fn (Notification $row): array => $row->getAttributes())->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach (['Cedarline', 'سيدارلاين', 'sales_over_time', 'Export control', 'ضبط التصدير', 'Zephyr', 'Quillfeather', (string) $clerk->name] as $secret) {
            self::assertStringNotContainsString($secret, $everything);
        }

        // The same policy saying the same thing again today is not news.
        $this->travel(2)->hours();
        $this->export($clerk)->assertCreated();
        $this->evaluate();
        self::assertSame(1, Notification::query()->where('type', 'legal_guardrail')->where('user_id', $reader->id)->count());
    }

    #[Test]
    public function an_operation_nothing_was_said_about_is_nobodys_news(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'observe']));
        [, $clerk] = $this->people();

        $this->export($clerk)->assertCreated();
        self::assertSame(1, LegalGuardrailDecision::query()->withoutGlobalScopes()->where('effect', 'proceeded')->count(), 'it was written down');

        $this->evaluate();
        self::assertSame(0, Notification::query()->where('type', 'legal_guardrail')->count());
    }

    /** One for the breach and not one for each operation, to the people who can put it right. */
    #[Test]
    public function with_no_policy_the_people_responsible_are_told_once_however_many_operations_go_ahead(): void
    {
        $this->establishedBreach($this->ruleInForce());
        [$reader, $clerk, $elsewhere] = $this->people();
        $responsible = $this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $elsewhereToo = $this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->otherCompany->id]);

        $said = rawurldecode((string) $this->export($clerk)->assertCreated()->headers->get('X-Guardrail-Message'));
        self::assertStringContainsString('advice only', $said);
        self::assertStringContainsString('Whoever looks after compliance', $said, 'the clerk has no page to put it right on');
        $this->export($clerk, 'sales_by_product')->assertCreated();
        self::assertSame(2, ReportExport::query()->where('status', ReportExport::COMPLETED)->count(), 'both finished');

        $this->evaluate();
        $this->travel(25)->hours();
        $this->export($clerk)->assertCreated();
        $this->evaluate();

        self::assertSame([1, 0, 0, 0, 0], array_map($this->saidTo(...), [$responsible, $reader, $clerk, $elsewhere, $elsewhereToo]));
        $told = Notification::query()->where('user_id', $responsible->id)->where('type', 'legal_guardrail')->sole();
        self::assertStringStartsWith('/legal/guardrails/decisions/', (string) $told->deep_link);
        self::assertStringContainsString('Put right what it names', (string) $told->body);
        self::assertStringContainsString('صحّح ما تذكره', (string) $told->body_ar);
        $everything = json_encode($told->getAttributes(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach (['Cedarline', 'سيدارلاين', 'sales_over_time', 'Zephyr', 'Quillfeather', (string) $clerk->name] as $secret) {
            self::assertStringNotContainsString($secret, $everything);
        }

        // Another breach is news. The first, once it is alone again, is not: it was told before.
        $this->travel(2)->hours();
        $second = $this->establishedBreach();
        $this->export($clerk)->assertCreated();
        $this->evaluate();
        self::assertSame(2, $this->saidTo($responsible));

        $this->putRight($second);
        $this->travel(2)->hours();
        $this->export($clerk)->assertCreated();
        $this->evaluate();
        self::assertSame(2, $this->saidTo($responsible));
    }

    #[Test]
    public function a_breach_put_right_before_anybody_was_told_is_not_announced(): void
    {
        $breach = $this->establishedBreach($this->ruleInForce());
        [, $clerk] = $this->people();
        $responsible = $this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->export($clerk)->assertCreated();

        $this->putRight($breach);
        $this->evaluate();

        self::assertSame(0, $this->saidTo($responsible));
    }

    #[Test]
    public function every_hold_is_said_and_one_that_waits_too_long_is_said_again_and_put_on_a_list(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval', ['escalate_after_hours' => 4]));
        [$reader, $clerk] = $this->people();
        $this->export($clerk)->assertStatus(409);
        $this->export($clerk, 'sales_by_product')->assertStatus(409);

        $this->evaluate();
        self::assertSame(2, $this->saidTo($reader));

        // Each opens the operation it is about, for the person who was told.
        foreach (LegalGuardrailDecision::query()->withoutGlobalScopes()->pluck('id') as $held) {
            $told = Notification::query()->where('user_id', $reader->id)->where('dedupe_key', 'guardrail:held:'.$held)->sole();
            self::assertSame('/legal/guardrails/decisions/'.$held.'?entity='.$this->entity->id, $told->deep_link);
            $this->actingAs($reader)->getJson('/api/v1/legal/guardrails/decisions/'.$held)->assertOk();
        }

        // Not yet: the policy gives four hours.
        $this->travel(3)->hours();
        $this->escalate();
        self::assertSame(0, Task::query()->withoutGlobalScopes()->where('kind', Task::GUARDRAIL_ESCALATION)->count());

        // One of the two is answered in time. The other is not.
        $answered = (int) LegalGuardrailDecision::query()->withoutGlobalScopes()->orderBy('id')->value('id');
        $this->approveAs($this->officer(), (int) Approval::query()->withoutGlobalScopes()->forSubject(LegalGuardrailDecision::SUBJECT_TYPE, $answered)->value('id'));

        $this->travel(2)->hours();
        $this->escalate();
        $this->escalate();

        $opened = Task::query()->withoutGlobalScopes()->where('kind', Task::GUARDRAIL_ESCALATION)->get();
        self::assertCount(1, $opened, 'once, and not for the one that was answered');
        self::assertNotSame($answered, (int) $opened->first()?->subject_id);
        self::assertSame((int) $this->entity->id, (int) $opened->first()?->legal_entity_id, 'the work belongs to the entity the hold is about');

        $this->evaluate();
        self::assertSame(3, $this->saidTo($reader));
        self::assertSame('danger', Notification::query()->where('user_id', $reader->id)->latest('id')->value('severity'));
    }

    /** A legal person with no company has readers of its own, by a grant that names it. */
    #[Test]
    public function an_entity_with_no_company_is_heard_by_whoever_was_let_into_it(): void
    {
        $this->policyInForce($this->about('draft.finalise'), self::says('approval', ['trigger' => LegalGuardrailPolicyVersion::EVERY_TIME, 'escalate_after_hours' => 1]));
        DB::table('legal_entity_companies')->where('legal_entity_id', $this->entity->id)->delete();
        [$reader, , $elsewhere] = $this->people();
        DB::table('user_legal_entity_access')->insert(['user_id' => $reader->id, 'legal_entity_id' => $this->entity->id]);

        $met = $this->guardrails()->run(new GuardrailAttempt(
            operation: 'draft.finalise', actor: $this->actAs($this->owner), companyIds: [], legalEntityIds: [(int) $this->entity->id],
            subjectKey: 'letter:1', request: ['to' => 'approved'],
        ), static fn (): string => 'finalised');
        self::assertNotContains('finalised', $met, 'it was held');

        $this->evaluate();
        self::assertSame([1, 0], [$this->saidTo($reader), $this->saidTo($elsewhere)]);

        $this->travel(2)->hours();
        $this->escalate();
        $this->evaluate();
        self::assertSame([2, 0], [$this->saidTo($reader), $this->saidTo($elsewhere)]);
        self::assertNull(Notification::query()->where('user_id', $reader->id)->value('company_id'));
    }

    /** Whoever may let it through is asked by the guardrail, which also says when nobody answered. */
    #[Test]
    public function a_held_operation_is_not_announced_a_second_time_as_a_request_for_a_decision(): void
    {
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => LegalGuardrailPolicyVersion::EVERY_TIME]));
        [, $clerk] = $this->people();
        $this->export($clerk)->assertStatus(409);
        // A policy nobody has agreed to yet is a request like any other.
        [, $problems] = app(PolicyRegistry::class)->propose($this->about('draft.finalise'), self::says(), $this->actAs($this->owner));
        self::assertSame([], $problems);

        $this->evaluate();
        $this->evaluate('legal_approval_pending');

        self::assertSame(1, $this->saidTo($this->officer()));
        $asked = Notification::query()->where('user_id', $this->officer()->id)->where('type', 'legal_approval_pending')->sole();
        self::assertSame(ApprovalOperation::POLICY_CHANGE, $asked->data['operation']);
    }

    /** The approval is invisible to a job that runs as nobody, and a hold it cannot see answered would look unanswered. */
    #[Test]
    public function a_hold_answered_while_the_job_waited_in_the_queue_is_left_alone(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval', ['escalate_after_hours' => 1]));
        [, $clerk] = $this->people();
        $held = (int) $this->export($clerk)->assertStatus(409)->json('guardrail.decision_id');
        $approval = Approval::query()->withoutGlobalScopes()->forSubject(LegalGuardrailDecision::SUBJECT_TYPE, $held)->value('id');
        $this->travel(2)->hours();

        Queue::fake();
        $this->nobody();
        $this->artisan('premier:escalate-guardrail-holds')->assertSuccessful();
        Queue::assertPushed(EscalateGuardrailHold::class, 1);
        $this->approveAs($this->officer(), (int) $approval);

        $this->nobody();
        $this->app->call([new EscalateGuardrailHold($held, null, (int) $this->entity->id), 'handle']);
        self::assertSame(0, Task::query()->withoutGlobalScopes()->where('kind', Task::GUARDRAIL_ESCALATION)->count());
    }

    #[Test]
    public function a_job_queued_for_another_entity_finds_nothing(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval'));
        [, $clerk] = $this->people();
        $held = (int) $this->export($clerk)->assertStatus(409)->json('guardrail.decision_id');

        $this->nobody();
        $this->app->call([new EscalateGuardrailHold($held, null, (int) $this->otherEntity->id), 'handle']);
        $this->app->call([new EscalateGuardrailHold($held, (int) $this->company->id, null), 'handle']);
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());

        $this->app->call([new EscalateGuardrailHold($held, null, (int) $this->entity->id), 'handle']);
        self::assertSame(1, Task::query()->withoutGlobalScopes()->count());
    }

    /** A company nobody has matched to a legal entity yet: the hold is about its books, and so is the work. */
    #[Test]
    public function a_hold_about_a_company_is_put_on_that_companys_list(): void
    {
        DB::table('legal_entity_companies')->where('company_id', $this->company->id)->delete();
        $this->policyInForce(
            ['scope_kind' => LegalGuardrailPolicy::SCOPE_COMPANY, 'company_id' => $this->company->id, 'operation' => 'export.produce'],
            self::says('approval', ['trigger' => LegalGuardrailPolicyVersion::EVERY_TIME, 'escalate_after_hours' => 1]),
        );
        [, $clerk] = $this->people();
        $held = (int) $this->export($clerk)->assertStatus(409)->json('guardrail.decision_id');

        $this->nobody();
        $this->app->call([new EscalateGuardrailHold($held, (int) $this->otherCompany->id, null), 'handle']);
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());

        $this->travel(2)->hours();
        $this->escalate();

        $task = Task::query()->withoutGlobalScopes()->sole();
        self::assertSame(Task::GUARDRAIL_ESCALATION, $task->kind);
        self::assertSame((int) $this->company->id, (int) $task->company_id);
        self::assertNull($task->legal_entity_id);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0: User, 1: User, 2: User} who may read these pages here, who asks for reports, who may read them elsewhere */
    private function people(): array
    {
        return [
            $this->staff(),
            $this->userWith([Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW], [$this->company->id]),
            $this->staff([], [$this->otherCompany->id]),
        ];
    }

    /** Closed as a fixture: how a breach is closed is not what this file is about. */
    private function putRight(LegalRisk $breach): void
    {
        $officer = $this->officer();

        LegalRisk::query()->withoutGlobalScopes()->whereKey($breach->id)->update([
            'remediation_state' => RiskVocabulary::ACCEPTED, 'closed_by' => $officer->id, 'closed_at' => now(),
            'closure_note' => 'Looked at and closed.',
            'closure_approval_id' => $this->spentClosure((int) $breach->legal_entity_id, $officer),
        ]);
    }

    private function export(User $by, string $report = 'sales_over_time'): TestResponse
    {
        return $this->actingAs($by)->postJson('/api/v1/exports', [
            'report' => $report, 'format' => 'csv', 'range' => 'custom',
            'from' => '2026-05-01', 'to' => '2026-05-31', 'mode' => 'sync',
        ]);
    }

    private function evaluate(string $type = 'legal_guardrail'): void
    {
        $this->nobody();
        $this->artisan('notifications:evaluate --type='.$type)->assertSuccessful();
    }

    private function escalate(): void
    {
        $this->nobody();
        $this->artisan('premier:escalate-guardrail-holds')->assertSuccessful();
    }

    /** A schedule and a queue have nobody signed in. */
    private function nobody(): void
    {
        $this->app['auth']->forgetGuards();
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);
    }

    private function saidTo(User $reader): int
    {
        return Notification::query()->where('type', 'legal_guardrail')->where('user_id', $reader->id)->count();
    }
}
