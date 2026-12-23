<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Models\Approval;
use App\Models\LegalGuardrailDecision;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;

/**
 * Where nobody is sitting in front of the operation: a report sent on a schedule, and the assistant
 * looking something up.
 */
final class GuardrailUnattendedTest extends TestCase
{
    use GuardrailWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-18 08:00:00', 'Asia/Dubai'));
        $this->buildGuardrailWorld();
        $this->app->instance(IntegrationSignal::class, new IntegrationSignal);
        Storage::fake((string) config('premier.exports.disk', 'local'));
    }

    // ------------------------------------------------------------------ the schedule

    #[Test]
    public function a_held_schedule_waits_and_arrives_the_same_day_once_somebody_releases_it(): void
    {
        $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        $schedule = $this->schedule();

        $this->deliver();
        $this->deliver();

        self::assertSame(0, ReportExport::query()->count());
        self::assertSame(['skipped', null], [$schedule->refresh()->last_status, $schedule->last_slot]);
        self::assertStringContainsString('Export control', (string) $schedule->last_reason);
        self::assertStringContainsString('ضبط التصدير', (string) $schedule->last_reason_ar);
        self::assertSame(1, $this->requests(), 'every firing asked the same question again');

        $decision = LegalGuardrailDecision::query()->withoutGlobalScopes()->sole();
        self::assertSame(['schedule', (int) $schedule->user_id], [$decision->made_by, $decision->actor_id]);

        $this->approveAs($this->officer(), (int) Approval::query()->withoutGlobalScopes()->where('operation', 'legal.guardrail.release')->value('id'));

        $this->deliver();
        self::assertSame([1, 'delivered'], [ReportExport::query()->count(), $schedule->refresh()->last_status]);

        $this->deliver();
        self::assertSame(1, ReportExport::query()->count(), 'the same morning was delivered twice');
    }

    #[Test]
    public function a_refused_schedule_says_why_and_does_not_ask_again_that_day(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->policyInForce($this->about(over: ['legal_rule_version_id' => $rule->id]), self::says('enforcement'));
        $schedule = $this->schedule();

        $this->deliver();

        self::assertSame(0, ReportExport::query()->count());
        self::assertSame(['skipped', '2026-11-18'], [$schedule->refresh()->last_status, $schedule->last_slot]);
        self::assertSame(1, LegalGuardrailDecision::query()->withoutGlobalScopes()->where('effect', 'blocked')->count());
    }

    // ------------------------------------------------------------------ the assistant

    #[Test]
    public function the_assistant_reads_nothing_a_policy_holds_and_is_not_told_which_policy(): void
    {
        $this->policyInForce($this->about('assistant.tool_call'), self::says('approval', ['trigger' => 'every_time']));
        $asker = $this->asker();

        $refusal = $this->refusedBy(fn () => $this->lookUp($asker));

        self::assertSame(ToolRefused::HELD, $refusal->reason);
        foreach (['Export control', 'ضبط التصدير'] as $ours) {
            self::assertStringNotContainsString($ours, json_encode([$refusal->getMessage(), $refusal->said], JSON_UNESCAPED_UNICODE) ?: '');
        }

        $approval = Approval::query()->withoutGlobalScopes()->where('operation', 'legal.guardrail.release')->sole();
        self::assertSame(['tool' => 'list_metrics'], $approval->payload['summary']);

        // Released once, for whatever the model asks next, and once only.
        $this->approveAs($this->officer(), (int) $approval->id);
        $this->lookUp($asker);
        $this->refusedBy(fn () => $this->lookUp($asker));
        self::assertSame(['released'], LegalGuardrailDecision::query()->withoutGlobalScopes()->where('effect', 'released')->pluck('effect')->all());
    }

    #[Test]
    public function somebody_who_may_not_use_a_tool_is_told_that_and_nothing_about_a_policy(): void
    {
        $this->policyInForce($this->about('assistant.tool_call'), self::says('approval', ['trigger' => 'every_time']));

        $refusal = $this->refusedBy(fn () => $this->lookUp($this->userWith([], [$this->company->id])));

        self::assertSame(ToolRefused::NOT_PERMITTED, $refusal->reason);
        self::assertSame(0, LegalGuardrailDecision::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------------ helpers

    private function schedule(): ReportSchedule
    {
        $owner = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW], [$this->company->id]);
        $owner->forceFill(['locale' => 'ar'])->save();

        /** @var ReportSchedule $schedule */
        $schedule = ReportSchedule::query()->create([
            'user_id' => $owner->id, 'name' => 'Daily sales',
            'definition' => ['report' => 'sales_over_time', 'range' => 'last_30_days'], 'definition_version' => 1,
            'format' => 'csv', 'cadence' => ReportSchedule::DAILY, 'hour' => 0, 'enabled' => true,
        ]);

        return $schedule;
    }

    private function deliver(): void
    {
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
        $this->travel(1)->hours();
    }

    private function requests(): int
    {
        return Approval::query()->withoutGlobalScopes()->where('operation', 'legal.guardrail.release')->count();
    }

    private function asker(): User
    {
        return $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->company->id]);
    }

    private function lookUp(User $asker): void
    {
        $this->actAs($asker);
        // From the container, as the assistant gets it: a guard only a test passes in guards nothing.
        app(ToolRegistry::class)->invoke('list_metrics', [], new ToolContext($asker, app(CompanyContext::class), 'en'));
    }

    private function refusedBy(callable $call): ToolRefused
    {
        try {
            $call();
        } catch (ToolRefused $refusal) {
            return $refusal;
        }

        self::fail('the lookup went ahead');
    }
}
