<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Jobs\KeepComplianceRegisters;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordDeadline;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflowRun;
use App\Models\LegalEntity;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** What a night changes in the compliance registers, and what it must leave alone. */
final class UpkeepTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
    }

    /** As the schedule runs it: nobody is signed in, and no scope is resolved for anybody. */
    private function night(string $at): void
    {
        $this->travelTo($at);
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();
        $this->artisan('premier:keep-compliance-registers')->assertSuccessful();
        $this->app->forgetScopedInstances();
    }

    private function row(int $id): ComplianceRecord
    {
        return ComplianceRecord::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    private function request(string $name, string $until, ?LegalEntity $entity = null): int
    {
        return $this->record('data_subject_request', '', [
            'request_type' => 'access', 'received_at' => '2026-06-10T08:00:00+00:00', 'channel' => 'email', 'person_name' => $name,
        ], ['retain_until' => $until], $entity);
    }

    #[Test]
    public function a_persons_data_is_erased_the_day_after_its_last_day_and_the_entry_stays(): void
    {
        $id = $this->request('Fixture Person', '2026-07-01');
        $kept = $this->request('Fixture Other', '2026-07-02');
        $notice = $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$id}/notices"), [
            'purpose' => 'request_answer', 'language' => 'en', 'recipient' => 'Fixture Person', 'body' => 'What is held about you.',
        ])->assertCreated()->json('data.id');

        // Its last day is a day it is still kept. Midnight in the business's own zone ends it.
        $this->night('2026-07-01 19:00:00');
        self::assertNotNull($this->row($id)->personal_data);

        $this->night('2026-07-01 22:30:00');
        $row = $this->row($id);
        self::assertNull(DB::table('compliance_records')->where('id', $id)->value('personal_data'));
        self::assertNotNull($row->personal_data_erased_at);
        self::assertSame(['data_subject_request', 'access'], [$row->kind, $row->data['request_type']]);
        self::assertNotNull($this->row($kept)->personal_data);

        $text = DB::table('compliance_notices')->where('id', $notice)->first();
        self::assertSame([null, null], [$text->recipient, $text->body]);

        // The page says that it is gone rather than showing an empty field, and the answer names nobody.
        $page = $this->actingAs($this->manager())->getJson($this->url("compliance-records/{$id}"))->assertOk();
        self::assertTrue(collect($page->json('data.fields'))->firstWhere('key', 'person_name')['erased']);
        self::assertStringNotContainsString('Fixture Person', (string) $page->getContent());

        $trail = DB::table('audit_logs')->whereIn('action', ['legal.record.personal_data_erased', 'legal.notice.erased'])->get();
        self::assertCount(2, $trail);
        self::assertStringNotContainsString('Fixture Person', $trail->toJson());

        // A second night finds nothing left to do.
        $this->night('2026-07-01 23:30:00');
        self::assertSame(2, DB::table('audit_logs')->whereIn('action', ['legal.record.personal_data_erased', 'legal.notice.erased'])->count());
    }

    #[Test]
    public function a_retired_entry_and_a_business_that_is_not_one_yet_keep_nobody_longer(): void
    {
        $draft = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Draft fixture', 'country_code' => 'AE', 'jurisdiction_id' => $this->country()->id, 'status' => 'draft',
        ]);
        $this->grant($this->manager(), $draft);
        $director = ['party_role' => 'director', 'party_kind' => 'person', 'party_name' => 'Fixture Director'];
        $retired = $this->record('kyc_party', '', $director, ['retain_until' => '2026-06-30']);
        $this->actingAs($this->manager())->patchJson($this->url("compliance-records/{$retired}/status"), ['status' => 'retired'])->assertOk();
        $drafted = $this->record('kyc_party', '', $director, ['retain_until' => '2026-06-30'], $draft);

        $this->activity('retail', $draft);
        $this->ruleForActivity('privacy.notice', 'retail');
        $this->night('2026-07-05 08:00:00');

        self::assertSame([null, null], DB::table('compliance_records')->whereIn('id', [$retired, $drafted])->pluck('personal_data')->all());
        self::assertSame(0, ComplianceRequirement::query()->withoutLegalEntityScope()->where('legal_entity_id', $draft->id)->count(), 'a business nobody has finished recording was given a duty');
    }

    #[Test]
    public function the_last_day_is_on_the_due_list_and_a_letter_to_a_person_needs_one(): void
    {
        $id = $this->request('Fixture Person', '2026-07-01');
        $due = collect($this->actingAs($this->manager())->getJson($this->url('compliance-due-items'))->json('data'))->firstWhere('key', "record:{$id}:retain_until");
        self::assertSame(['2026-07-01', 16], [$due['due_on'], $due['days_left']]);

        $breach = $this->record('breach', 'Fixture incident', ['detected_at' => '2026-06-10T08:00:00+00:00']);
        $letter = ['purpose' => 'subject_notice', 'language' => 'en', 'recipient' => 'Fixture Person', 'body' => 'Your account was read.'];
        $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$breach}/notices"), $letter)
            ->assertStatus(422)->assertJsonPath('problems.0', 'required:retain_until');

        $this->patchJson($this->url("compliance-records/{$breach}"), ['retain_until' => '2026-12-31'])->assertOk();
        $this->postJson($this->url("compliance-records/{$breach}/notices"), $letter)->assertCreated();
        $this->night('2027-01-01 08:00:00');
        self::assertNotNull(ComplianceNotice::query()->withoutLegalEntityScope()->sole()->erased_at);
    }

    #[Test]
    public function a_rule_approved_later_dates_an_open_incident_and_settled_lines_are_not_rewritten(): void
    {
        $id = $this->record('breach', 'Fixture incident', ['detected_at' => '2026-06-10T08:00:00+00:00', 'aware_at' => '2026-06-12T06:00:00+00:00']);
        $line = static fn (): ComplianceRecordDeadline => ComplianceRecordDeadline::query()->withoutLegalEntityScope()->where('compliance_record_id', $id)->sole();
        $before = $line();
        self::assertSame('no_approved_rule', $before->state);

        $this->night('2026-06-15 10:00:00');
        self::assertSame($before->id, $line()->id, 'a line that says the same was written again');

        $rule = $this->clock('privacy.breach_notice', 3);
        $this->night('2026-06-16 01:00:00');
        self::assertSame(['dated', '2026-06-15', $rule->id], [$line()->state, $line()->due_on->toDateString(), $line()->legal_rule_version_id]);

        $dated = $line()->id;
        $this->night('2026-06-17 01:00:00');
        self::assertSame($dated, $line()->id);
    }

    #[Test]
    public function a_monthly_workflow_opens_once_a_month_by_itself(): void
    {
        $this->actingAs($this->manager())->postJson($this->url('compliance-workflows'), [
            'title' => 'Fixture check', 'module_key' => 'internal_controls', 'recurrence' => 'monthly', 'starts_on' => '2026-06-20',
            'steps' => [['title' => 'Look', 'due_in_days' => 3]],
        ])->assertCreated();
        $runs = static fn (): array => ComplianceWorkflowRun::query()->withoutLegalEntityScope()->orderBy('id')->get()
            ->map(static fn (ComplianceWorkflowRun $run): string => $run->started_on->toDateString())->all();

        $this->night('2026-06-19 08:00:00');
        self::assertSame([], $runs());

        foreach (['2026-06-20 08:00:00', '2026-06-21 08:00:00', '2026-07-19 08:00:00'] as $night) {
            $this->night($night);
        }
        self::assertSame(['2026-06-20'], $runs());

        $this->night('2026-07-20 08:00:00');
        self::assertSame(['2026-06-20', '2026-07-20'], $runs());
    }

    #[Test]
    public function a_new_law_reaches_the_entity_without_anybody_asking_and_only_that_entity(): void
    {
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $this->activity('hosting');
        $this->activity('retail', $neighbour);
        $this->ruleForActivity('hosting.residency', 'hosting');

        $this->night('2026-06-16 01:00:00');
        $rows = ComplianceRequirement::query()->withoutLegalEntityScope()->where('applicability', 'applies')->get();
        self::assertSame([$this->entity()->id], $rows->pluck('legal_entity_id')->all());
        self::assertSame('unknown', $rows[0]->status, 'a duty nobody has looked at is not met');
    }

    #[Test]
    public function every_entity_is_looked_at_and_the_schedule_does_it_daily(): void
    {
        Queue::fake();
        $this->entity();
        LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Planned fixture', 'kind' => 'planned', 'country_code' => 'AE', 'status' => 'draft']);
        $this->artisan('premier:keep-compliance-registers')->assertSuccessful();
        Queue::assertPushed(KeepComplianceRegisters::class, 2);
        $this->artisan('premier:keep-compliance-registers', ['--entity' => 999_999])->assertFailed();

        $events = array_filter(app(Schedule::class)->events(), static fn ($event): bool => str_contains((string) $event->command, 'keep-compliance-registers'));
        self::assertSame(['40 3 * * *'], array_values(array_map(static fn ($event): string => $event->expression, $events)));
    }
}
