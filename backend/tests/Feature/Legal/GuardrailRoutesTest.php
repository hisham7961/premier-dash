<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Http\Guardrails\GuardrailAnswer;
use App\Jobs\RunReportExport;
use App\Models\AdviserAssignment;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;

/**
 * The guardrails met over HTTP, by somebody who never opened the screen that sets them.
 */
final class GuardrailRoutesTest extends TestCase
{
    use EngagesAnAdviser;
    use GuardrailWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();
        $this->app->instance(IntegrationSignal::class, new IntegrationSignal);
        Storage::fake((string) config('premier.exports.disk', 'local'));
    }

    // ------------------------------------------------------------------ files

    #[Test]
    public function a_held_export_writes_no_file_and_goes_out_once_when_it_is_released(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval'));
        $clerk = $this->clerk();

        $held = $this->askForAReport($clerk)->assertStatus(409);
        $held->assertJsonPath('error', GuardrailAnswer::HELD)
            ->assertJsonPath('guardrail.release.state', 'waiting')
            ->assertJsonPath('guardrail.policy.title', 'Export control')
            ->assertJsonPath('guardrail.policy.title_ar', 'ضبط التصدير')
            ->assertJsonPath('guardrail.policy.version_number', 1);
        self::assertSame(0, $this->files());

        // Released where every approval is decided, by somebody else, against what they read.
        $officer = $this->officer();
        $approval = $this->actingAs($officer)->getJson('/api/v1/legal/approvals/'.$held->json('guardrail.release.approval_id'))->assertOk();
        self::assertEquals(['report' => 'sales_over_time', 'format' => 'csv', 'from' => '2026-06-01', 'to' => '2026-06-30'], $approval->json('data.payload.summary'));
        $this->actingAs($officer)->postJson('/api/v1/legal/approvals/'.$approval->json('data.id').'/approval', [
            'seen_digest' => $approval->json('data.payload_digest'),
        ])->assertOk();
        self::assertSame(0, $this->files(), 'approving is not producing');

        $this->askForAReport($clerk)->assertCreated();
        self::assertSame(1, $this->files());

        $this->askForAReport($clerk)->assertStatus(409);
        self::assertSame(1, $this->files());
    }

    #[Test]
    public function a_refusal_says_which_policy_and_which_rule_in_the_readers_language(): void
    {
        $rule = $this->refusingPolicy('export.produce');
        $clerk = $this->clerk();

        $english = $this->askForAReport($clerk, headers: ['X-Locale' => 'en'])->assertStatus(423);
        $english->assertJsonPath('error', GuardrailAnswer::BLOCKED)
            ->assertJsonPath('guardrail.rule_version', 'fixture.records '.$rule->version_label)
            ->assertJsonPath('guardrail.release', null)
            ->assertJsonPath('guardrail.may_open', false);
        self::assertStringContainsString('Export control', (string) $english->json('message'));
        self::assertStringContainsString((string) $rule->version_label, (string) $english->json('message'));

        $arabic = $this->askForAReport($clerk, headers: ['X-Locale' => 'ar'])->assertStatus(423);
        self::assertSame($arabic->json('guardrail.reason_ar'), $arabic->json('message'));
        self::assertStringContainsString('ضبط التصدير', (string) $arabic->json('message'));

        foreach (['Zephyr', 'Quillfeather', 'زفير'] as $secret) {
            self::assertStringNotContainsString($secret, json_encode([$english->json(), $arabic->json()], JSON_UNESCAPED_UNICODE) ?: '');
        }

        // Somebody who may not export at all is told that, and learns of no policy.
        $reader = $this->userWith([Permissions::SALES_VIEW], [$this->company->id]);
        $forbidden = $this->askForAReport($reader)->assertForbidden();
        self::assertNull($forbidden->json('guardrail'));
        self::assertStringNotContainsString('Export control', (string) $forbidden->getContent());
        self::assertSame(0, $this->files());
    }

    #[Test]
    public function advice_arrives_beside_the_file_and_not_in_place_of_it(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'warn']));

        $answer = $this->askForAReport($this->clerk(), headers: ['X-Locale' => 'ar'])->assertCreated();

        self::assertSame('warned', $answer->headers->get(GuardrailAnswer::HEADER_EFFECT));
        self::assertStringContainsString('ضبط التصدير', rawurldecode((string) $answer->headers->get(GuardrailAnswer::HEADER_MESSAGE)));
        self::assertNull($answer->json('guardrail'));
        self::assertSame(1, $this->files());
    }

    /** That a breach is on record is for the business to say, and an engagement for its reports does not say it. */
    #[Test]
    public function somebody_from_outside_is_told_that_it_waits_and_not_over_what(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval'));

        $held = $this->askFromOutside()->assertStatus(409);
        $held->assertJsonPath('message', 'The business wants somebody there to look at this before it goes on. It is waiting for them.')
            ->assertJsonPath('guardrail.reason_ar', 'تريد المنشأة أن يطّلع أحد فيها على هذا قبل أن يمضي، وهو بانتظاره.')
            ->assertJsonPath('guardrail.release.state', 'waiting')
            ->assertJsonPath('guardrail.policy.title', null)
            ->assertJsonPath('guardrail.rule_version', null)
            ->assertJsonPath('guardrail.may_open', false);

        foreach (['Export control', 'ضبط التصدير', 'breach', 'fixture.records'] as $theirs) {
            self::assertStringNotContainsString($theirs, json_encode($held->json(), JSON_UNESCAPED_UNICODE) ?: '');
        }
    }

    #[Test]
    public function somebody_from_outside_is_given_the_file_and_not_the_advice_beside_it(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('advisory', ['advice' => 'warn']));

        $answer = $this->askFromOutside()->assertCreated();

        foreach ([GuardrailAnswer::HEADER_EFFECT, GuardrailAnswer::HEADER_DECISION, GuardrailAnswer::HEADER_MESSAGE] as $header) {
            self::assertNull($answer->headers->get($header), $header);
        }
        self::assertSame(1, LegalGuardrailDecision::query()->withoutGlobalScopes()->where('effect', 'warned')->count(), 'and the business has it on record');
    }

    #[Test]
    public function a_report_somebody_may_not_have_is_refused_as_it_always_was(): void
    {
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));

        // May export, may not see the finances. No request for a release is raised over it.
        $this->askForAReport($this->clerk(), 'financial_summary')->assertForbidden()->assertJsonPath('error', 'not_permitted');
        $this->askForAReport($this->clerk(), 'no_such_report')->assertStatus(422);

        self::assertSame(0, LegalGuardrailDecision::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_released_period_is_the_days_it_had_when_it_was_released(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00', 'Asia/Dubai'));
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        $clerk = $this->clerk();
        $month = ['range' => 'this_month', 'from' => null, 'to' => null];

        $held = $this->askForAReport($clerk, over: $month)->assertStatus(409);
        $this->approveAs($this->officer(), (int) $held->json('guardrail.release.approval_id'));

        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'Asia/Dubai'));
        $this->askForAReport($clerk, over: $month)->assertStatus(409);
        self::assertSame(0, $this->files(), 'December went out on the release of November');
    }

    #[Test]
    public function a_released_report_reaches_the_worker_after_it_is_there_to_be_read(): void
    {
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        config(['premier.exports.inline_wait_seconds' => 0]);
        Queue::fake();
        $clerk = $this->clerk();

        $held = $this->askForAReport($clerk, over: ['mode' => 'async'])->assertStatus(409);
        Queue::assertNothingPushed();
        $this->approveAs($this->officer(), (int) $held->json('guardrail.release.approval_id'));

        $this->askForAReport($clerk, over: ['mode' => 'async'])->assertStatus(202);
        Queue::assertPushed(RunReportExport::class, static fn (RunReportExport $job): bool => $job->afterCommit === true);
    }

    // ------------------------------------------------------------------ approvals

    #[Test]
    public function an_approval_a_policy_refuses_stays_undecided(): void
    {
        $this->refusingPolicy('approval.grant');
        $approval = $this->approvalWaitingFor($this->entity);
        $officer = $this->officer();

        $this->decide($officer, $approval)->assertStatus(423)->assertJsonPath('guardrail.operation', 'approval.grant');
        self::assertSame(Approval::PENDING, $approval->fresh()?->status);

        // Saying no is always possible. A guardrail that held a refusal would keep the door open.
        $this->actingAs($officer)->postJson('/api/v1/legal/approvals/'.$approval->id.'/refusal', [
            'seen_digest' => $approval->payload_digest,
        ])->assertOk();
    }

    #[Test]
    public function the_guardrails_own_approvals_are_never_held_by_a_guardrail(): void
    {
        $this->policyInForce($this->about('approval.grant'), self::says('approval', ['trigger' => 'every_time']));
        $approval = $this->approvalWaitingFor($this->entity);
        $officer = $this->officer();

        $held = $this->decide($officer, $approval)->assertStatus(409);

        /** @var Approval $release */
        $release = Approval::query()->withoutGlobalScopes()->findOrFail($held->json('guardrail.release.approval_id'));
        $this->decide($this->owner, $release)->assertOk();
        $this->decide($officer, $approval)->assertOk();
        self::assertSame(Approval::APPROVED, $approval->fresh()?->status);
    }

    // ------------------------------------------------------------------ closing and drafts

    #[Test]
    public function a_period_moves_no_further_while_a_policy_refuses_and_may_always_go_back(): void
    {
        $period = $this->openMonth();
        $closer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [$this->company->id]);
        $url = '/api/v1/legal/closing/periods/'.$period->id;

        $this->actingAs($closer)->patchJson($url, ['status' => ClosingLifecycle::IN_REVIEW])->assertOk();
        $this->refusingPolicy('closing.advance');

        $this->actingAs($closer)->patchJson($url, ['status' => ClosingLifecycle::IN_PROGRESS])->assertOk();
        $this->actingAs($closer)->patchJson($url, ['status' => ClosingLifecycle::IN_REVIEW])
            ->assertStatus(423)->assertJsonPath('guardrail.operation', 'closing.advance');
        self::assertSame(ClosingLifecycle::IN_PROGRESS, $period->fresh()?->status);
    }

    #[Test]
    public function a_closed_period_stays_closed_while_a_policy_holds_its_reopening(): void
    {
        $period = $this->openMonth();
        $period->forceFill(['status' => ClosingLifecycle::APPROVED])->save();
        $this->policyInForce($this->about('closing.reopen'), self::says('approval', ['trigger' => 'every_time']));

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING], [$this->company->id]))
            ->postJson('/api/v1/legal/closing/periods/'.$period->id.'/reopening', ['reason' => 'Marrowbone invoice arrived late.'])
            ->assertStatus(409);

        self::assertSame(ClosingLifecycle::APPROVED, $period->fresh()?->status);
        // The reason is bound to the release and copied nowhere.
        self::assertStringNotContainsString('Marrowbone', json_encode([
            LegalGuardrailDecision::query()->withoutGlobalScopes()->get(), Approval::query()->withoutGlobalScopes()->get(),
        ]) ?: '');
    }

    #[Test]
    public function a_letter_is_not_marked_ready_while_a_policy_refuses(): void
    {
        $this->refusingPolicy('draft.finalise');
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], [$this->company->id]);
        $letter = $this->letter($this->entity);
        $url = '/api/v1/legal/entities/'.$this->entity->id.'/correspondence/'.$letter->id.'/state';

        $this->actingAs($clerk)->postJson($url, ['to' => CorrespondenceVocabulary::APPROVED])
            ->assertStatus(423)->assertJsonPath('guardrail.operation', 'draft.finalise');
        self::assertSame(CorrespondenceVocabulary::INTERNAL_DRAFT, $letter->fresh()?->state);

        // Another step of the same letter is not what the policy is about.
        $this->actingAs($clerk)->postJson($url, ['to' => CorrespondenceVocabulary::WITHDRAWN])->assertOk();
    }

    #[Test]
    public function a_letter_of_somebody_else_is_not_found_and_nothing_is_said_about_policies(): void
    {
        $this->refusingPolicy('draft.finalise');
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], [$this->company->id]);
        $theirs = $this->letter($this->otherEntity);

        $this->actingAs($clerk)
            ->postJson('/api/v1/legal/entities/'.$this->entity->id.'/correspondence/'.$theirs->id.'/state', ['to' => CorrespondenceVocabulary::APPROVED])
            ->assertNotFound();
        self::assertSame(0, LegalGuardrailDecision::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------------ helpers

    /** Exports reports for a living and holds nothing legal. */
    private function clerk(): User
    {
        return $this->clerk ??= $this->userWith([Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW], [$this->company->id]);
    }

    private ?User $clerk = null;

    /** An adviser asking for a file of the obligations they were let in to read. */
    private function askFromOutside(): TestResponse
    {
        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->entity, ['areas' => ['obligations', 'reports'], 'may_take_copies' => true]);
        $this->assign($engagement, AdviserAssignment::REGISTER, 'report:requirements');

        return $this->actingAs($adviser->fresh() ?? $adviser)->withHeaders(['X-Locale' => 'en'])
            ->postJson('/api/v1/legal/entities/'.$this->entity->id.'/compliance-reports/exports', ['dataset' => 'requirements', 'format' => 'csv']);
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $over
     */
    private function askForAReport(User $by, string $report = 'sales_over_time', array $headers = [], array $over = []): TestResponse
    {
        return $this->actingAs($by)->postJson('/api/v1/exports', array_filter($over + [
            'report' => $report, 'format' => 'csv', 'range' => 'custom',
            'from' => '2026-06-01', 'to' => '2026-06-30', 'mode' => 'sync',
        ], static fn (mixed $value): bool => $value !== null), $headers);
    }

    private function decide(User $by, Approval $approval): TestResponse
    {
        return $this->actingAs($by)->postJson('/api/v1/legal/approvals/'.$approval->id.'/approval', [
            'seen_digest' => $approval->payload_digest,
        ]);
    }

    private function approvalWaitingFor(LegalEntity $entity): Approval
    {
        $asker = $this->actAs($this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS]));

        [$approval, $problems] = app(ApprovalGate::class)->request(
            operation: 'legal.document.share_external', by: $asker, payload: ['paper' => 1], legalEntityId: (int) $entity->id,
        );
        self::assertSame([], $problems);

        /** @var Approval $approval */
        return $approval;
    }

    private function refusingPolicy(string $operation): LegalRuleVersion
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->policyInForce($this->about($operation, ['legal_rule_version_id' => $rule->id]), self::says('enforcement'));

        return $rule;
    }

    private function openMonth(): ClosingPeriod
    {
        [$period, $problems] = app(ClosingWorkspace::class)->open(
            $this->company, ClosingScope::MONTH, CarbonImmutable::parse('2026-11-15'), $this->actAs($this->owner),
        );
        self::assertSame([], $problems);

        /** @var ClosingPeriod $period */
        return $period;
    }

    private function letter(LegalEntity $entity): LegalCorrespondence
    {
        /** @var LegalCorrespondence $letter */
        $letter = LegalCorrespondence::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'direction' => CorrespondenceVocabulary::OUTGOING,
            'classification' => CorrespondenceVocabulary::TAX_ASSESSMENT,
            'subject' => 'Fixture reply', 'subject_ar' => 'رد تجريبي',
            'state' => CorrespondenceVocabulary::INTERNAL_DRAFT,
        ]);

        return $letter;
    }

    private function files(): int
    {
        return ReportExport::query()->count();
    }
}
