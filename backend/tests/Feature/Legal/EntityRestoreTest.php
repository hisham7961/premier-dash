<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityAuthorityDesk;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Officer\OfficerMandates;
use App\Domain\Legal\Restore\RestoredCopy;
use App\Domain\Legal\Work\StandingTasks;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RestoresFromACopy;
use Tests\Support\StrategyRecords;
use Tests\TestCase;

/**
 * One legal entity's records come back from a backup, and nobody else's are touched.
 *
 * The copy here is a second schema of the test database: every table as it stood, taken before
 * the damage. In use it is the database a backup was restored into.
 */
final class EntityRestoreTest extends TestCase
{
    use RefreshDatabase;
    use RestoresFromACopy;

    private LegalEntity $lost;

    private LegalEntity $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        $this->owner = $this->userWith([], [], true);
        $country = Jurisdiction::query()->create(['code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN]);
        $this->lost = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Harbour Holding', 'country_code' => 'KW', 'jurisdiction_id' => $country->id]);
        $this->other = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Saltmarsh Holding', 'country_code' => 'KW', 'jurisdiction_id' => $country->id]);

        foreach ([$this->lost, $this->other] as $entity) {
            $path = "legal-documents/{$entity->id}/licence.pdf";
            Storage::disk('local')->put($path, 'The licence of '.$entity->name);
            $paper = DB::table('ai_attachments')->insertGetId([
                'legal_entity_id' => $entity->id, 'user_id' => $this->owner->id, 'company_ids' => '[]', 'original_name' => 'licence.pdf', 'mime' => 'application/pdf', 'extension' => 'pdf',
                'bytes' => 20, 'sha256' => hash('sha256', 'The licence of '.$entity->name), 'path' => $path, 'kind' => 'document', 'state' => 'ready', 'created_at' => now(),
            ]);
            $its = ['legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()];
            $words = ['title' => 'A record of '.$entity->name, 'title_ar' => 'سجل'];
            DB::table('legal_documents')->insert($its + $words + ['ai_attachment_id' => $paper, 'classification' => 'legal_opinion', 'jurisdiction_id' => $country->id, 'recorded_by' => $this->owner->id]);
            DB::table('legal_cases')->insert($its + $words + ['type' => 'dispute', 'forum' => 'between_the_parties', 'posture' => 'brought_against_us', 'description' => 'A record', 'description_ar' => 'سجل', 'recorded_at' => now()]);
            DB::table('legal_costs')->insert($its + ['category' => 'advisor_fee', 'state' => 'incurred', 'amount' => '1', 'currency' => 'KWD', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'incurred_on' => '2026-01-10', 'description' => 'A record', 'description_ar' => 'سجل', 'recorded_at' => now()]);
            DB::table('approvals')->insert($its + ['operation' => 'legal.scenario.approve', 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => str_repeat('a', 64), 'status' => 'rejected', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
            DB::table('what_if_scenarios')->insert($its + ['user_id' => $this->owner->id, 'name' => $entity->name, 'definition' => '{}', 'legal_scenario_type' => 'growth', 'legal_definition' => '{}', 'legal_definition_version' => 1]);
        }
    }

    #[Test]
    public function a_row_that_is_there_is_never_changed_back(): void
    {
        $this->takeACopy();
        DB::table('legal_cases')->where('legal_entity_id', $this->lost->id)->update(['title' => 'Settled since the copy was made']);
        DB::table('legal_costs')->where('legal_entity_id', $this->lost->id)->delete();

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertStringContainsString("\n1 row(s) put back", $said);
        self::assertSame('Settled since the copy was made', DB::table('legal_cases')->where('legal_entity_id', $this->lost->id)->value('title'));
    }

    /** A wish that waited in the connectivity center waits for nobody after a restore: whoever still wants it asks again. */
    #[Test]
    public function what_waited_for_an_approval_in_the_connectivity_center_waits_no_more(): void
    {
        $its = ['legal_entity_id' => $this->lost->id];
        $asked = DB::table('approvals')->insertGetId($its + ['operation' => 'legal.scenario.approve', 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => str_repeat('b', 64), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $its += ['approval_id' => $asked];
        $wish = $its + ['version' => 1, 'state' => 'proposed', 'why' => 'A record', 'proposed_by' => $this->owner->id, 'proposed_at' => now()];
        $word = $its + ['version' => 1, 'state' => 'proposed', 'because' => 'A record', 'proposed_by' => $this->owner->id];
        $waited = [
            'enterprise_targets' => ['refused', $wish + ['process' => 'order_to_cash', 'measure' => 'hours', 'value' => '3', 'owner_id' => $this->owner->id, 'from_day' => '2026-01-01']],
            'enterprise_processes' => ['refused', $wish + ['process' => 'order_to_cash', 'definition' => '{}']],
            'fabric_case_rules' => ['refused', $wish + ['kind' => 'order_invoice', 'amount' => '1', 'currency' => 'KWD']],
            'enterprise_supply_rules' => ['withdrawn', $wish + ['kind' => 'dividing', 'about' => 'orders', 'says' => '{}']],
            'fabric_authorities' => ['withdrawn', $word + ['fact' => 'stock', 'from_day' => '2026-01-01', 'is_usual' => true, 'compared' => '[]']],
            'fabric_trust_targets' => ['withdrawn', $word + ['dataset' => 'orders', 'fresh_minutes' => 60]],
            'connect_manifests' => ['withdrawn', ['state' => 'waiting', 'version' => 1] + $its + ['key' => "own{$this->lost->id}_shop", 'told' => '{}', 'digest' => str_repeat('c', 64), 'because' => 'A record', 'authors' => json_encode([$this->owner->id]), 'proven' => '{}', 'written_by' => $this->owner->id, 'written_at' => now()]],
        ];

        foreach ($waited as $table => [, $row]) {
            DB::table($table)->insert($row);
        }

        $this->takeACopy();
        $this->lose($this->lost->id);
        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertSame('withdrawn', DB::table('approvals')->where('id', $asked)->value('status'));

        foreach ($waited as $table => [$comesBack]) {
            self::assertSame([$comesBack], DB::table($table)->where('legal_entity_id', $this->lost->id)->pluck('state')->all(), $table);
        }
    }

    #[Test]
    public function a_number_that_belongs_to_somebody_else_now_stops_the_whole_restore(): void
    {
        $this->takeACopy();
        $number = DB::table('legal_costs')->where('legal_entity_id', $this->lost->id)->value('id');
        $this->lose($this->lost->id);
        DB::table('legal_costs')->where('legal_entity_id', $this->other->id)->update(['id' => $number]);
        $others = $this->everythingBut($this->lost->id);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(1, $code);
        self::assertStringContainsString('Some numbers in legal_costs belong to somebody else now.', $said);
        self::assertSame([], array_filter($this->rowsOf($this->lost->id)), 'part of it was put back');
        self::assertSame($others, $this->everythingBut($this->lost->id));
    }

    #[Test]
    public function a_record_is_never_hung_from_a_row_that_became_another_entitys(): void
    {
        // An approval of a company, which no entity had when the copy was made.
        $approval = DB::table('approvals')->insertGetId([
            'operation' => 'legal.scenario.approve', 'scope_kind' => 'global', 'payload' => '{}', 'payload_digest' => str_repeat('a', 64),
            'status' => 'rejected', 'decided_by' => $this->owner->id, 'decided_at' => now(),
        ]);
        DB::table('what_if_scenarios')->where('legal_entity_id', $this->lost->id)->update(['planning_approval_id' => $approval]);
        $this->takeACopy();
        $this->lose($this->lost->id);
        DB::table('approvals')->where('id', $approval)->update(['scope_kind' => 'legal_entity', 'legal_entity_id' => $this->other->id]);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(1, $code);
        self::assertStringContainsString('Something in approvals that rows of what_if_scenarios name belongs to somebody else now.', $said);
        self::assertSame([], array_filter($this->rowsOf($this->lost->id)));
    }

    #[Test]
    public function what_a_row_names_and_is_gone_is_treated_as_the_database_would_have_treated_it(): void
    {
        $author = $this->userWith([]);
        DB::table('what_if_scenarios')->where('legal_entity_id', $this->lost->id)->update(['user_id' => $author->id]);
        DB::table('legal_documents')->where('legal_entity_id', $this->lost->id)->update(['recorded_by' => $author->id]);
        $this->takeACopy();
        $this->lose($this->lost->id);
        DB::table('users')->where('id', $author->id)->delete();

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertSame([], $this->rowsOf($this->lost->id)['what_if_scenarios'], 'somebody\'s own scenario goes with their account');
        self::assertStringContainsString('what_if_scenarios: left out, because a row of users it goes with is no longer here (1)', $said);
        self::assertNull(DB::table('legal_documents')->where('legal_entity_id', $this->lost->id)->value('recorded_by'));
    }

    /** A notice names the request it waits for and could not come back without it. Neither lets anybody do anything. */
    #[Test]
    public function an_open_request_comes_back_closed_and_brings_back_what_names_it(): void
    {
        $its = ['legal_entity_id' => $this->lost->id, 'created_at' => now(), 'updated_at' => now()];
        $asked = fn (string $status, ?string $until = null): int => (int) DB::table('approvals')->insertGetId($its + [
            'operation' => 'legal.scenario.approve', 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => str_repeat('b', 64), 'status' => $status, 'expires_at' => $until,
        ] + ($status === 'approved' ? ['decided_by' => $this->owner->id, 'decided_at' => '2026-02-01', 'decision_note' => 'Agreed'] : []));
        [$waiting, $signed, $agreed] = [$asked('pending'), $asked('approved'), $asked('approved', now()->addWeek()->toDateTimeString())];
        $record = DB::table('compliance_records')->insertGetId($its + ['module_key' => 'privacy', 'kind' => 'incident', 'label' => 'A record']);

        foreach ([$waiting, $signed] as $request) {
            DB::table('compliance_notices')->insert($its + ['compliance_record_id' => $record, 'purpose' => 'authority_notice', 'language' => 'en', 'recipient' => 'An authority', 'body' => 'A draft', 'approval_id' => $request]);
        }

        $room = DB::table('legal_data_rooms')->insertGetId($its + ['name' => 'A room', 'recipient' => 'An auditor', 'purpose' => 'A review', 'opens_at' => now()->subDay(), 'closes_at' => now()->addMonth()]);
        DB::table('legal_data_room_links')->insert($its + ['legal_data_room_id' => $room, 'holder' => 'Somebody', 'token_hash' => str_repeat('c', 64), 'expires_at' => now()->addWeek()]);
        $this->takeACopy();
        $this->lose($this->lost->id);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertStringContainsString('approvals: a request nobody had answered comes back withdrawn (1)', $said);
        self::assertSame([$waiting, $signed], DB::table('compliance_notices')->where('legal_entity_id', $this->lost->id)->orderBy('approval_id')->pluck('approval_id')->all());

        $request = Approval::query()->withoutGlobalScopes()->with('events')->findOrFail($waiting);
        self::assertSame([Approval::WITHDRAWN, [ApprovalEvent::WITHDRAWN]], [$request->status, $request->events->pluck('action')->all()]);

        foreach ([$signed, $agreed] as $given) {
            $given = Approval::query()->withoutGlobalScopes()->findOrFail($given);
            // Who signed and when is part of what they signed. Nothing more is done on it.
            self::assertSame([true, $this->owner->id, '2026-02-01', 'Agreed'], [$given->isApproved(), (int) $given->decided_by, $given->decided_at?->toDateString(), $given->decision_note]);
            self::assertFalse($given->isUsable());
        }

        self::assertNotNull(DB::table('legal_data_room_links')->where('legal_data_room_id', $room)->sole()->revoked_at, 'a link somebody still holds would open the room again');
    }

    /** It may have been taken back since the copy was made. Whoever wants it to work gives it leave again. */
    #[Test]
    public function the_legal_officer_works_on_no_leave_out_of_an_old_copy(): void
    {
        $by = app(LegalEntityContext::class)->runOnly((int) $this->lost->id, fn () => app(OfficerMandates::class)->give($this->lost, ['hour' => 0], $this->owner));
        self::assertSame([], $by[1]);
        $this->travelTo(now()->addDay());
        $this->takeACopy();
        $this->lose($this->lost->id);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertStringContainsString('legal_officer_mandates: leave for the legal officer that stood comes back taken back (1)', $said);
        $leave = DB::table('legal_officer_mandates')->where('legal_entity_id', $this->lost->id)->sole();
        self::assertSame([false, true, null, $this->owner->id], [$leave->enabled, $leave->ended_at !== null, $leave->ended_by, $leave->granted_by]);
        $this->artisan('premier:run-legal-officer')->expectsOutputToContain('0 turns of the legal officer queued.')->assertSuccessful();
    }

    /** Each of them may have been taken back or removed since the copy was made. */
    #[Test]
    public function what_let_somebody_do_something_and_what_came_round_by_itself_come_back_closed(): void
    {
        $its = ['legal_entity_id' => $this->lost->id, 'created_at' => now(), 'updated_at' => now()];
        $clerk = $this->userWith([Permissions::LEGAL_VIEW], []);
        $letIn = fn () => DB::table('user_legal_entity_access')->insert($its + ['user_id' => $clerk->id]);
        $letIn();
        [$grant, $problems] = app(EntityAuthorityDesk::class)->give($this->owner, $clerk->refresh(), Permissions::BOOKS_APPROVE, $this->lost, 'Closes the year of 2025', null);
        self::assertSame([], $problems);
        self::assertSame([Permissions::BOOKS_APPROVE => [(int) $this->lost->id]], CompanyAuthority::standingAtEntities($clerk));

        [$task, $problems] = app(LegalEntityContext::class)->runOnly((int) $this->lost->id, fn () => app(StandingTasks::class)->save($this->lost, ['title' => 'Pay the old agent', 'cadence' => 'daily', 'hour' => 0, 'assigned_to' => $this->owner->id], $this->owner));
        self::assertSame([], $problems);

        $agreed = (int) DB::table('approvals')->insertGetId($its + ['operation' => 'legal.intercompany.relate', 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => str_repeat('b', 64), 'status' => 'approved', 'decided_by' => $this->owner->id, 'decided_at' => now(), 'consumed_at' => now(), 'consumed_by' => $this->owner->id]);
        [$first, $second] = [min($this->lost->id, $this->other->id), max($this->lost->id, $this->other->id)];
        $sideBySide = DB::table('intercompany_relationships')->insertGetId(['legal_entity_id' => $first, 'counterparty_legal_entity_id' => $second, 'state' => 'in_force', 'approval_id' => $agreed, 'approved_by' => $this->owner->id, 'approved_at' => now(), 'purpose' => 'The loan of 2025', 'created_at' => now(), 'updated_at' => now()]);

        $room = fn (?string $letOut): int => (int) DB::table('legal_data_rooms')->insertGetId($its + ['name' => 'A room', 'recipient' => 'An auditor', 'purpose' => 'A review', 'opens_at' => now()->subDay(), 'closes_at' => now()->addYear(), 'released_at' => $letOut]);
        [$letOut, $prepared] = [$room(now()->toDateTimeString()), $room(null)];

        $period = fn (string $month, string $status): int => (int) DB::table('legal_closing_periods')->insertGetId($its + ['scope' => 'month', 'period_start' => $month.'-01', 'period_end' => $month.'-28', 'label' => $month, 'status' => $status, 'opened_at' => now()]);
        $accepted = fn (int $of): int => (int) DB::table('legal_closing_exceptions')->insertGetId($its + [
            'closing_period_id' => $of, 'hold_reason' => 'step_open', 'hold_subject' => 'bank', 'hold_digest' => str_repeat('d', 64), 'missing' => 'A statement', 'missing_ar' => 'كشف', 'because' => 'The bank is late', 'until' => now()->addYear()->toDateString(), 'asked_at' => now(), 'accepted_at' => now(),
        ]);
        [$ofAnOpenOne, $ofAClosedOne] = [$accepted($period('2026-01', 'in_review')), $accepted($period('2026-02', 'approved'))];

        $duty = (int) DB::table('legal_obligations')->insertGetId($its + ['jurisdiction_id' => $this->lost->jurisdiction_id, 'obligation_key' => 'a.duty', 'topic' => 'licensing', 'recurrence' => 'one_off', 'period_key' => 'once', 'origin' => 'manual', 'manual_provenance' => 'A letter', 'manual_title' => 'A duty', 'applicability' => 'yes', 'compliance_status' => 'pending', 'computed_status' => 'non_compliant', 'lifecycle_state' => 'in_progress', 'determined_at' => now()]);
        $judged = (int) DB::table('legal_obligation_overrides')->insertGetId($its + ['legal_obligation_id' => $duty, 'overridden_from' => 'non_compliant', 'status' => 'pending', 'override_reason' => 'The authority gave us a month', 'permission_held' => Permissions::LEGAL_MANAGE_OBLIGATIONS, 'state' => 'in_force', 'approval_id' => $agreed, 'decided_at' => now()]);

        $this->travelTo(now()->addDay());
        $this->takeACopy();
        $this->lose($this->lost->id);
        DB::table('tasks')->delete();

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);
        self::assertSame(0, $code, $said);

        // Whoever is let into the company again is given what they may do there again.
        $letIn();
        self::assertSame([], CompanyAuthority::standingAtEntities($clerk->fresh()));
        self::assertSame([$clerk->id, $this->owner->id, 'Closes the year of 2025'], array_values((array) DB::table('user_entity_permissions')->where('id', $grant->id)->sole(['user_id', 'granted_by', 'purpose'])));

        $row = DB::table('intercompany_relationships')->where('id', $sideBySide)->sole();
        self::assertSame(['revoked', $this->owner->id, true], [$row->state, $row->approved_by, $row->revoked_at !== null]);

        self::assertFalse(DB::table('legal_standing_tasks')->where('id', $task->id)->value('enabled'));
        $this->travelTo(now()->addDay());
        $this->artisan('premier:open-standing-tasks')->assertSuccessful();
        self::assertSame(0, DB::table('tasks')->count());

        self::assertSame([$letOut => true, $prepared => false], DB::table('legal_data_rooms')->where('legal_entity_id', $this->lost->id)->orderBy('id')->get()->mapWithKeys(static fn (object $one): array => [$one->id => $one->ended_at !== null])->all());
        self::assertSame([$ofAnOpenOne => 'taken_back', $ofAClosedOne => null], DB::table('legal_closing_exceptions')->orderBy('id')->pluck('ended_because', 'id')->all());

        self::assertSame(['ended', 'taken_back'], array_values((array) DB::table('legal_obligation_overrides')->where('id', $judged)->sole(['state', 'ended_because'])));
        self::assertSame('non_compliant', DB::table('legal_obligations')->where('id', $duty)->value('compliance_status'));
    }

    /** An old copy is no authority to search the web for a company, and none to pay for it. */
    #[Test]
    public function the_strategic_center_comes_back_off_and_its_budgets_ended(): void
    {
        $its = ['legal_entity_id' => $this->lost->id, 'created_at' => now(), 'updated_at' => now()];
        DB::table('strategy_companies')->insert($its + ['is_on' => true, 'turned_at' => '2026-02-01', 'turned_by' => $this->owner->id, 'turned_because' => 'A year of growth']);
        $budget = fn (string $state): int => (int) DB::table('research_budgets')->insertGetId($its + [
            'version' => $state === 'waiting' ? 2 : 1, 'state' => $state, 'currency' => 'KWD', 'month_money' => '30', 'month_usd' => '97', 'paid_sources' => true, 'asked_by' => $this->owner->id,
        ] + ($state === 'waiting' ? [] : ['decided_by' => $this->owner->id, 'decided_at' => '2026-02-01']));
        [$inForce, $waiting] = [$budget('in_force'), $budget('waiting')];
        DB::table('ai_budgets')->insert($its + ['scope' => 'company', 'period' => 'monthly', 'limit_usd' => '97', 'is_enabled' => true, 'paid_sources' => true, 'research_budget_id' => $inForce]);
        $this->takeACopy();
        $this->lose($this->lost->id);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertStringContainsString('strategy_companies: a company whose strategic center was on comes back with it off (1)', $said);
        self::assertFalse(DB::table('strategy_companies')->where('legal_entity_id', $this->lost->id)->value('is_on'));
        self::assertSame([$inForce => 'ended', $waiting => 'withdrawn'], DB::table('research_budgets')->where('legal_entity_id', $this->lost->id)->orderBy('id')->pluck('state', 'id')->all());
        self::assertFalse(DB::table('ai_budgets')->where('research_budget_id', $inForce)->value('is_enabled'));
        // Who approved it and when is part of what is on record.
        self::assertSame($this->owner->id, DB::table('research_budgets')->where('id', $inForce)->value('decided_by'));
    }

    /** Each of them stands as it does once somebody took the request back, and none waits for an answer nobody can give. */
    #[Test]
    public function what_waited_in_the_strategic_center_comes_back_as_if_its_request_had_been_taken_back(): void
    {
        StrategyRecords::makeFor($this->lost, $this->owner);
        $its = ['legal_entity_id' => $this->lost->id];
        $one = static fn (string $table): object => DB::table($table)->where($its)->orderBy('id')->firstOrFail();
        $request = (int) DB::table('approvals')->insertGetId($its + [
            'operation' => 'strategy.plan.approve', 'scope_kind' => 'legal_entity', 'payload' => '{}', 'payload_digest' => str_repeat('b', 64), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sent = ['state' => 'waiting', 'approval_id' => $request, 'digest' => str_repeat('d', 64), 'submitted_by' => $this->owner->id, 'submitted_at' => now()];
        $decision = $one('strategy_decision_versions')->decision_id;
        $opportunity = $one('strategy_opportunities')->id;
        $guardian = $one('strategy_guardians')->id;
        $times = ['created_at' => now(), 'updated_at' => now()];

        foreach (['strategy_guardian_proposals', 'strategy_score_proposals', 'strategy_officer_mandates', 'strategy_opportunity_moves'] as $table) {
            DB::table($table)->where($its)->delete();
        }

        DB::table('strategy_plan_versions')->where('id', $one('strategy_plan_versions')->id)->update($sent);
        DB::table('strategy_decision_versions')->where('id', $one('strategy_decision_versions')->id)->update($sent);
        DB::table('strategy_decisions')->where('id', $decision)->update(['state' => 'awaiting_approval', 'state_before' => null, 'deferred_until' => null]);
        DB::table('strategy_opportunities')->where('id', $opportunity)->update(['stage' => 'awaiting_approval', 'revision' => 4]);
        DB::table('strategy_opportunity_moves')->insert($its + $times + ['opportunity_id' => $opportunity, 'round' => 1, 'kind' => 'step', 'from_stage' => 'awaiting_approval', 'to_stage' => 'approved', 'state' => 'waiting', 'approval_id' => $request]);
        DB::table('strategy_guardian_proposals')->insert($its + $times + ['guardian_id' => $guardian, 'instead_of' => 1, 'title' => 'Look earlier', 'settings' => '{}', 'changes' => '{}', 'state' => 'proposed', 'proposed_by' => $this->owner->id, 'approval_id' => $request]);
        DB::table('strategy_score_proposals')->insert($its + $times + ['model' => 'brand', 'instead_of' => 1, 'weights' => '{}', 'least_coverage' => 50, 'title' => 'Other weights', 'changes' => '{}', 'because' => 'A new year', 'proposed_by' => $this->owner->id, 'state' => 'proposed', 'approval_id' => $request]);
        $way = $one('strategy_remedies')->id;
        DB::table('strategy_remedies')->where('id', $way)->update(['state' => 'waiting', 'weight' => 'material', 'approval_id' => $request, 'holder_id' => $this->owner->id, 'due_on' => '2026-03-01', 'because' => 'It is worth it', 'version' => 2]);
        $mandate = $its + $times + ['terms' => '{}', 'because' => 'A start', 'responsible_id' => $this->owner->id, 'proposed_by' => $this->owner->id, 'approval_id' => $request];
        DB::table('strategy_officer_mandates')->insert([['version' => 1, 'state' => 'in_force', 'decided_by' => $this->owner->id, 'decided_at' => '2026-02-01'] + $mandate, ['version' => 2, 'state' => 'proposed', 'decided_by' => null, 'decided_at' => null] + $mandate]);
        $this->takeACopy();
        $this->lose($this->lost->id);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(0, $code, $said);
        self::assertStringContainsString('strategy_officer_mandates: a mandate in force comes back laid down (1)', $said);
        self::assertSame(['laid_down', 'withdrawn'], DB::table('strategy_officer_mandates')->where($its)->orderBy('version')->pluck('state')->all());
        // Who approved it and when is part of what is on record.
        self::assertSame([$this->owner->id, true], [$one('strategy_officer_mandates')->decided_by, $one('strategy_officer_mandates')->ended_at !== null]);

        foreach (['strategy_plan_versions', 'strategy_decision_versions'] as $table) {
            $written = $one($table);
            self::assertSame(['draft', null, null, null, null], [$written->state, $written->approval_id, $written->digest, $written->submitted_by, $written->submitted_at], $table);
        }

        self::assertSame('under_review', DB::table('strategy_decisions')->where('id', $decision)->value('state'));
        $step = DB::table('strategy_decision_steps')->where('decision_id', $decision)->orderByDesc('id')->firstOrFail();
        self::assertSame(['withdrawn', 'awaiting_approval', 'under_review', 1], [$step->step, $step->from_state, $step->to_state, $step->version]);
        self::assertSame(['plan', 5, 'withdrawn'], [$one('strategy_opportunities')->stage, $one('strategy_opportunities')->revision, $one('strategy_opportunity_moves')->state]);
        self::assertSame(['withdrawn', 'withdrawn'], [$one('strategy_guardian_proposals')->state, $one('strategy_score_proposals')->state]);
        $offered = DB::table('strategy_remedies')->where('id', $way)->sole();
        self::assertSame(['offered', null, null, null, 3], [$offered->state, $offered->approval_id, $offered->holder_id, $offered->because, $offered->version]);
    }

    #[Test]
    public function what_the_database_would_never_have_let_go_stops_the_restore_and_is_named(): void
    {
        $this->takeACopy();
        $this->lose($this->lost->id);
        $this->loose(fn () => DB::table('jurisdictions')->delete());

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(1, $code);
        self::assertStringContainsString('name something in jurisdictions that is no longer here. Put that back first.', $said);
        self::assertSame([], array_filter($this->rowsOf($this->lost->id)));
    }

    #[Test]
    public function what_was_recorded_since_and_takes_the_same_place_stops_it_without_a_word_of_either(): void
    {
        $this->takeACopy();
        $this->lose($this->lost->id);
        DB::table('what_if_scenarios')->insert(['user_id' => $this->owner->id, 'name' => 'Harbour Holding', 'definition' => '{}']);

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--write' => true, '--by' => $this->owner->email]);

        self::assertSame(1, $code);
        self::assertStringContainsString('The database refused it over what_if_scenarios_user_id_name_unique (SQLSTATE 23505). Something recorded since is in the way.', $said);
        self::assertStringNotContainsString('Harbour', $said, 'the message of the database carries the rows it was given');
        self::assertSame([], array_filter($this->rowsOf($this->lost->id)));
        self::assertSame('O', DB::scalar("select tgenabled from pg_trigger where tgrelid = 'legal_entities'::regclass and not tgisinternal limit 1"), 'the rules of a table were left asleep');
    }

    #[Test]
    public function a_file_goes_to_the_folder_of_its_own_entity_or_nowhere(): void
    {
        $papers = fn () => DB::table('restored.ai_attachments')->where('legal_entity_id', $this->lost->id);
        $this->takeACopy();
        $this->lose($this->lost->id);

        foreach (["legal-documents/{$this->other->id}/licence.pdf", "legal-documents/{$this->lost->id}/../{$this->other->id}/licence.pdf", '/etc/passwd'] as $elsewhere) {
            $papers()->update(['path' => $elsewhere]);
            [$code, $said] = $this->restoreEntity($this->lost->id, ['--files' => $this->restoredFiles(), '--write' => true, '--by' => $this->owner->email]);
            self::assertSame(1, $code, $elsewhere);
            self::assertStringContainsString('not in the folder of this legal entity', $said);
            self::assertSame('The licence of Saltmarsh Holding', Storage::disk('local')->get("legal-documents/{$this->other->id}/licence.pdf"));
        }

        // The right place and the wrong words: held to what was recorded when it arrived.
        $papers()->update(['path' => "legal-documents/{$this->lost->id}/licence.pdf"]);
        file_put_contents("{$this->restoredFiles()}/legal-documents/{$this->lost->id}/licence.pdf", 'Another paper altogether');
        [$code, $said] = $this->restoreEntity($this->lost->id, ['--files' => $this->restoredFiles(), '--write' => true, '--by' => $this->owner->email]);
        self::assertSame(0, $code, $said);
        self::assertStringContainsString('1 that were not the file recorded and were taken away again', $said);
        self::assertSame([], Storage::disk('local')->files("legal-documents/{$this->lost->id}"));
    }

    #[Test]
    public function a_copy_in_another_database_is_opened_beside_the_one_in_use_and_not_in_its_place(): void
    {
        $live = DB::connection();
        $copy = RestoredCopy::in('restored_somewhere');

        [$code, $said] = $this->restoreEntity($this->lost->id, ['--from' => 'restored_somewhere']);
        self::assertSame([1, true], [$code, str_contains($said, 'could not be opened')]);

        self::assertSame('restored_somewhere', $copy?->connection->getDatabaseName());
        self::assertSame($live, DB::connection());
        self::assertNotSame($live, $copy->connection);
        self::assertSame($live->getConfig('host'), $copy->connection->getConfig('host'));
    }

    #[Test]
    public function it_wants_a_copy_of_this_installation_and_an_owner_who_answers_for_it(): void
    {
        $this->takeACopy();
        $live = (string) DB::connection()->getDatabaseName();

        foreach ([
            'no copy named' => [['--from' => ''], 'Name the database'],
            'the database in use' => [['--schema' => 'public'], 'It cannot be the one in use'],
            'nobody answers for it' => [['--write' => true], 'Name the owner'],
            'not an owner' => [['--write' => true, '--by' => $this->userWith([])->email], 'Name the owner'],
        ] as $case => [$with, $sentence]) {
            [$code, $said] = $this->restoreEntity($this->lost->id, $with + ['--from' => $live]);
            self::assertSame(2, $code, $case);
            self::assertStringContainsString($sentence, $said, $case);
        }

        [$code, $said] = $this->restoreEntity(999999);
        self::assertSame([1, true], [$code, str_contains($said, 'no legal entity with this number')]);

        DB::statement('alter table restored.legal_costs drop column description');
        [$code, $said] = $this->restoreEntity($this->lost->id);
        self::assertSame([1, true], [$code, str_contains($said, 'another version of this application') && str_contains($said, 'Different: legal_costs.')]);

        DB::table('restored.legal_entities')->where('id', $this->lost->id)->update(['created_at' => '2020-01-01']);
        [$code, $said] = $this->restoreEntity($this->lost->id);
        self::assertSame([1, true], [$code, str_contains($said, 'is not the one that has it now')]);
    }
}
