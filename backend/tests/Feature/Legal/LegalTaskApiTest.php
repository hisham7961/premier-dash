<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §7's task surface — `TaskBoard`'s first caller, and the gate on everything it refuses.
 *
 * The domain tests in `TaskBoardTest` hold what the writer does. This file holds what a reader meets:
 * that opening work goes through the obligation it is about, that the statutory date is never
 * accepted from a client, that the absence of a deadline is always named, and that a reader without
 * `legal.manage_obligations` can see the board and change nothing on it.
 */
final class LegalTaskApiTest extends TestCase
{
    use RefreshDatabase;

    // -------------------------------------------------------------------------------
    // Opening work
    // -------------------------------------------------------------------------------

    #[Test]
    public function opening_a_task_against_an_obligation_answers_201_with_the_task(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);

        $body = $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
                'kind' => Task::OBLIGATION_FILING,
                'title' => 'File the Q4 return',
                'target_on' => '2027-01-20',
            ])
            ->assertCreated()
            ->json();

        self::assertSame(Task::OBLIGATION_FILING, $body['data']['kind']);
        self::assertSame('File the Q4 return', $body['data']['title']);
        self::assertSame('2027-01-20', $body['data']['target_on']);
        self::assertSame(Task::OPEN, $body['data']['state']);
        self::assertSame((int) $obligation->id, $body['data']['subject']['id']);
        self::assertSame(1, Task::query()->withoutGlobalScope(TaskScope::class)->count());
    }

    #[Test]
    public function opening_the_same_work_twice_hands_back_the_same_task(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);

        $payload = ['kind' => Task::OBLIGATION_FILING, 'title' => 'File the Q4 return'];
        $url = '/api/v1/legal/obligations/'.$obligation->id.'/tasks';

        $first = $this->actingAs($reader)->postJson($url, $payload)->assertCreated()->json('data.id');
        $second = $this->actingAs($reader)->postJson($url, $payload)->assertCreated()->json('data.id');

        self::assertSame($first, $second);
    }

    #[Test]
    public function a_task_can_be_assigned_in_the_same_request_that_opens_it(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $worker = $this->userWith([Permissions::LEGAL_VIEW], [$this->firstCompanyId()]);

        $body = $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
                'kind' => Task::OBLIGATION_FILING,
                'title' => 'File it',
                'assign_to' => $worker->id,
            ])
            ->assertCreated()
            ->json();

        self::assertSame((int) $worker->id, $body['data']['assigned_to']);
        self::assertSame(
            (int) $reader->id,
            $body['data']['assigned_by'],
            'The assigner is the signed-in caller, never the assignee.',
        );
        self::assertNotNull($body['data']['assigned_at']);
        self::assertSame([], $body['meta']['assignment_problems']);
    }

    #[Test]
    public function an_unknown_assignee_leaves_the_task_open_and_says_so(): void
    {
        // The task is real work and should exist even though the assignment failed. Refusing the
        // whole request would lose it over a mistyped id.
        [$reader, $obligation] = $this->readerWithObligation(write: true);

        $body = $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
                'kind' => Task::OBLIGATION_FILING,
                'title' => 'File it',
                'assign_to' => 999_999,
            ])
            ->assertCreated()
            ->json();

        self::assertNull($body['data']['assigned_to']);
        self::assertSame(['assignee_not_found'], $body['meta']['assignment_problems']);
    }

    #[Test]
    public function an_unknown_kind_is_refused_with_the_reason(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);

        $body = $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
                'kind' => 'file_the_thing',
                'title' => 'File it',
            ])
            ->assertStatus(422)
            ->json();

        self::assertSame(['unknown_kind:file_the_thing'], $body['problems']);
    }

    #[Test]
    public function the_route_accepts_no_statutory_date_at_all(): void
    {
        // The point of the whole design, held at the edge. A client sending `due_on` must not have it
        // stored, silently or otherwise — the obligation holds that date.
        [$reader, $obligation] = $this->readerWithObligation(write: true);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
                'kind' => Task::OBLIGATION_FILING,
                'title' => 'File it',
                'due_on' => '2030-01-01',
                'statutory_due_on' => '2030-01-01',
            ])
            ->assertCreated();

        $row = DB::table('tasks')->first();

        self::assertNotNull($row);
        self::assertFalse(property_exists($row, 'due_on'), 'There is no column for it to land in.');
        self::assertNull($row->target_on, 'And it did not leak into the target either.');
    }

    #[Test]
    public function an_obligation_outside_this_readers_scope_is_not_found(): void
    {
        [, $second] = $this->twoCompanies();
        $theirs = $this->obligationFor($this->linkedEntity($second, 'Theirs'));

        [$reader] = $this->readerWithObligation(write: true);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$theirs->id.'/tasks', [
                'kind' => Task::OBLIGATION_FILING,
                'title' => 'File theirs',
            ])
            ->assertNotFound();
    }

    // -------------------------------------------------------------------------------
    // The board
    // -------------------------------------------------------------------------------

    #[Test]
    public function the_board_presents_the_statutory_date_and_names_its_absence(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true, withDueDate: true);
        $this->openTask($reader, $obligation);

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertOk()->json('data.0');

        self::assertSame('2027-01-28', $row['statutory_due_on']);
        self::assertNull($row['deadline_absence'], 'There is a date, so there is no absence to name.');
        self::assertArrayHasKey('target_misses_the_deadline', $row);
    }

    #[Test]
    public function a_task_whose_obligation_has_no_date_names_the_absence_rather_than_leaving_it_blank(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $this->openTask($reader, $obligation);

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertOk()->json('data.0');

        self::assertNull($row['statutory_due_on']);
        self::assertSame(
            Task::DEADLINE_UNDATED,
            $row['deadline_absence'],
            'Both keys are always present and exactly one of them answers. A client rendering only '
                .'the date would print an empty cell with nothing to explain it.',
        );
    }

    #[Test]
    public function the_board_says_whose_date_it_is(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $this->openTask($reader, $obligation);

        $meta = $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertOk()->json('meta');

        self::assertNotSame('', (string) $meta['deadline_note']);
        self::assertSame(Task::STATES, $meta['states']);
        self::assertSame(Task::KINDS, $meta['kinds']);
    }

    #[Test]
    public function another_companys_task_is_not_on_this_readers_board(): void
    {
        [$first, $second] = $this->twoCompanies();

        $mine = $this->obligationFor($this->linkedEntity($first, 'Mine'));
        $theirs = $this->obligationFor($this->linkedEntity($second, 'Theirs'));

        $this->seedPermissions();
        $mineReader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$first->id]);
        $theirsReader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$second->id]);

        $this->openTask($mineReader, $mine, 'Mine');
        $theirId = $this->openTask($theirsReader, $theirs, 'Theirs');

        $rows = $this->actingAs($mineReader)->getJson('/api/v1/legal/tasks')->assertOk()->json('data');

        self::assertCount(1, $rows);
        self::assertSame('Mine', $rows[0]['title']);

        $this->actingAs($mineReader)
            ->patchJson('/api/v1/legal/tasks/'.$theirId, ['state' => Task::CANCELLED])
            ->assertNotFound();
    }

    /** Work somebody has to do does not go away when they turn to another company. */
    #[Test]
    public function a_companys_task_stays_on_the_board_while_the_reader_looks_at_another(): void
    {
        [$first, $second] = $this->twoCompanies();
        $this->seedPermissions();
        $both = $this->userWith([Permissions::LEGAL_VIEW], [$first->id, $second->id]);
        $one = $this->userWith([Permissions::LEGAL_VIEW], [$second->id]);

        Task::query()->withoutGlobalScopes()->create([
            'kind' => Task::AUDIT_REVIEW, 'scope_kind' => Task::SCOPE_COMPANY, 'company_id' => $first->id,
            'title' => 'Look at the books', 'state' => Task::OPEN,
        ]);

        foreach ([$first, $second] as $chosen) {
            self::assertCount(1, $this->actingAs($both)->getJson('/api/v1/legal/tasks?companies='.$chosen->id)->assertOk()->json('data'));
        }
        self::assertSame([], $this->actingAs($one)->getJson('/api/v1/legal/tasks?companies='.$first->id)->assertOk()->json('data'));
    }

    #[Test]
    public function work_is_not_given_to_somebody_who_cannot_open_it(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $filing = $this->openTask($reader, $obligation);
        $other = (int) Company::query()->orderByDesc('id')->value('id');

        foreach ([
            [$this->userWith([Permissions::DASHBOARD_VIEW], [$this->firstCompanyId()]), 'the_person_may_not_read_legal_work'],
            [$this->userWith([Permissions::LEGAL_VIEW], [$other]), 'the_person_does_not_reach_this_entity'],
        ] as [$person, $why]) {
            $this->actingAs($reader)
                ->postJson('/api/v1/legal/tasks/'.$filing.'/assignment', ['assigned_to' => $person->id])
                ->assertStatus(422)
                ->assertJsonPath('problems.0', $why);
        }

        self::assertNull(Task::query()->withoutGlobalScopes()->findOrFail($filing)->assigned_to);
    }

    #[Test]
    public function the_board_filters_by_state_and_by_assignee(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $worker = $this->userWith([Permissions::LEGAL_VIEW], [$this->firstCompanyId()]);

        $filing = $this->openTask($reader, $obligation, 'File it', Task::OBLIGATION_FILING);
        $this->openTask($reader, $obligation, 'Attach the receipt', Task::OBLIGATION_EVIDENCE);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/tasks/'.$filing.'/assignment', ['assigned_to' => $worker->id])
            ->assertOk();

        $assigned = $this->actingAs($reader)
            ->getJson('/api/v1/legal/tasks?assigned_to='.$worker->id)->assertOk()->json('data');
        self::assertCount(1, $assigned);
        self::assertSame($filing, $assigned[0]['id']);

        $unassigned = $this->actingAs($reader)
            ->getJson('/api/v1/legal/tasks?unassigned=1')->assertOk()->json('data');
        self::assertCount(1, $unassigned);
        self::assertSame('Attach the receipt', $unassigned[0]['title']);

        $blocked = $this->actingAs($reader)
            ->getJson('/api/v1/legal/tasks?state='.Task::BLOCKED)->assertOk()->json('data');
        self::assertSame([], $blocked);
    }

    // -------------------------------------------------------------------------------
    // Changing a task
    // -------------------------------------------------------------------------------

    #[Test]
    public function progress_and_a_target_can_be_recorded_in_one_request(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);

        $row = $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, [
                'state' => Task::IN_PROGRESS,
                'progress_percent' => 40,
                'progress_note' => 'Return drafted',
                'target_on' => '2027-01-20',
            ])
            ->assertOk()
            ->json('data');

        self::assertSame(Task::IN_PROGRESS, $row['state']);
        self::assertSame(40, $row['progress_percent']);
        self::assertSame('Return drafted', $row['progress_note']);
        self::assertSame('2027-01-20', $row['target_on']);
    }

    #[Test]
    public function blocking_without_a_reason_is_refused_with_the_reason_named(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);

        $body = $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['state' => Task::BLOCKED])
            ->assertStatus(422)
            ->json();

        self::assertSame(['blocked_states_no_reason'], $body['problems']);
        self::assertSame(Task::OPEN, $body['data']['state'], 'And the task is unchanged.');
    }

    #[Test]
    public function a_change_in_several_parts_is_made_whole_or_not_at_all(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);
        $url = '/api/v1/legal/tasks/'.$task;

        $refused = $this->actingAs($reader)->patchJson($url, ['state' => Task::BLOCKED, 'progress_percent' => 40, 'target_on' => '2027-01-20'])->assertStatus(422)->json('data');
        self::assertSame([Task::OPEN, null], [$refused['state'], $refused['target_on']]);
        self::assertSame(0, (int) Task::query()->withoutGlobalScopes()->findOrFail($task)->progress_percent);

        // The day goes with the work that is finished in the same breath.
        $done = $this->actingAs($reader)->patchJson($url, ['state' => Task::DONE, 'target_on' => '2027-01-20', 'completion_note' => 'Filed.'])->assertOk()->json('data');
        self::assertSame([Task::DONE, '2027-01-20'], [$done['state'], $done['target_on']]);
    }

    #[Test]
    public function finishing_a_task_records_the_person_and_reads_a_hundred_per_cent(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);

        $row = $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['state' => Task::DONE])
            ->assertOk()
            ->json('data');

        self::assertSame(Task::DONE, $row['state']);
        self::assertSame((int) $reader->id, $row['completed_by']);
        self::assertNotNull($row['completed_at']);
        self::assertSame(100, $row['progress_percent']);
        self::assertTrue($row['is_settled']);
    }

    #[Test]
    public function finishing_a_task_does_not_make_the_obligation_compliant(): void
    {
        // A hundred per cent on a task is a claim about effort. §9's compliance needs evidence and
        // `ObligationRegistry::markCompliant()` is the only thing that can say it.
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);

        $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['state' => Task::DONE])
            ->assertOk();

        self::assertSame(
            LegalObligation::PENDING,
            (string) $obligation->fresh()?->compliance_status,
            'Finishing the work says the work was done, not that the duty was met.',
        );
    }

    #[Test]
    public function a_settled_task_cannot_be_reopened(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);

        $this->actingAs($reader)->patchJson('/api/v1/legal/tasks/'.$task, ['state' => Task::DONE])->assertOk();

        $body = $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['state' => Task::OPEN])
            ->assertStatus(422)
            ->json();

        self::assertSame(['already_done'], $body['problems']);
    }

    #[Test]
    public function a_target_can_be_cleared_explicitly(): void
    {
        // `clear_target` rather than `target_on: null`, because a JSON null and an absent key are the
        // same thing to a partial update and "leave it alone" is the commoner intent.
        [$reader, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($reader, $obligation);

        $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['target_on' => '2027-01-20'])->assertOk();

        $row = $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['clear_target' => true])
            ->assertOk()->json('data');

        self::assertNull($row['target_on']);
    }

    #[Test]
    public function a_target_after_the_statutory_date_is_accepted_and_flagged(): void
    {
        [$reader, $obligation] = $this->readerWithObligation(write: true, withDueDate: true);
        $task = $this->openTask($reader, $obligation);

        $row = $this->actingAs($reader)
            ->patchJson('/api/v1/legal/tasks/'.$task, ['target_on' => '2027-02-10'])
            ->assertOk()->json('data');

        self::assertSame('2027-02-10', $row['target_on']);
        self::assertSame('2027-01-28', $row['statutory_due_on']);
        self::assertTrue($row['target_misses_the_deadline'], 'Reported, not refused.');
    }

    #[Test]
    public function a_task_that_does_not_exist_is_not_found(): void
    {
        [$reader] = $this->readerWithObligation(write: true);

        $this->actingAs($reader)->patchJson('/api/v1/legal/tasks/999999', ['state' => Task::DONE])
            ->assertNotFound();
        $this->actingAs($reader)->postJson('/api/v1/legal/tasks/999999/assignment', ['assigned_to' => 1])
            ->assertNotFound();
    }

    // -------------------------------------------------------------------------------
    // Permission
    // -------------------------------------------------------------------------------

    #[Test]
    public function a_reader_without_the_write_permission_sees_the_board_and_changes_nothing(): void
    {
        [$writer, $obligation] = $this->readerWithObligation(write: true);
        $task = $this->openTask($writer, $obligation);

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->firstCompanyId()]);

        $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertOk();

        $this->actingAs($reader)->patchJson('/api/v1/legal/tasks/'.$task, ['state' => Task::DONE])
            ->assertForbidden();
        $this->actingAs($reader)->postJson('/api/v1/legal/tasks/'.$task.'/assignment', ['assigned_to' => $reader->id])
            ->assertForbidden();
        $this->actingAs($reader)->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
            'kind' => Task::OBLIGATION_FILING, 'title' => 'Mine now',
        ])->assertForbidden();
    }

    #[Test]
    public function a_reader_without_legal_view_sees_nothing_at_all(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith([], [$first->id]);

        $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertForbidden();
    }

    // -------------------------------------------------------------------------------
    // Fixture
    // -------------------------------------------------------------------------------

    /** @return array{0: User, 1: LegalObligation} */
    #[Test]
    public function a_corrective_actions_words_are_masked_on_the_shared_board_too(): void
    {
        /*
         * Found by a review of this commit, and it is a gate removed rather than narrowed. Until
         * §21 arrived, no task on this board could name the people a matter is about: an obligation
         * task says "file the Q4 return". A corrective action on a risk says "write to the registrar
         * about the Al-Rayyan filing", and the risk register masks exactly these fields behind
         * `legal.view_sensitive_parties` — so published here in the clear they were the same words
         * at a second address for less.
         *
         * Masked by KIND, not for every task: masking an obligation's title would blank the board
         * for a reader the words were never about.
         */
        [$reader, $obligation] = $this->readerWithObligation(write: true);

        $entity = LegalEntity::query()->withoutLegalEntityScope()->whereKey($obligation->legal_entity_id)->sole();

        /** @var LegalRisk $risk */
        $risk = LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'Filed after the statutory date.',
            'description_ar' => 'قُدِّم بعد الموعد النظامي.',
            'severity' => 'high',
            'likelihood' => 'likely',
            'provenance' => 'observed',
            'determination' => 'possible',
            'remediation_state' => 'open',
            'detected_on' => '2026-11-01',
            'recorded_at' => now(),
        ]);

        [$action, $problems] = app(TaskBoard::class)->openCorrectiveAction(
            $risk,
            [
                'title' => 'Write to the registrar about the Al-Rayyan filing',
                'detail' => 'Al-Rayyan Trading WLL has no tax number on file.',
            ],
            $reader,
            $reader,
        );

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(Task::class, $action);

        // An obligation task beside it, which must NOT be masked.
        $this->openTask($reader, $obligation, 'File the Q4 return');

        $masked = $this->actingAs($reader)->getJson('/api/v1/legal/tasks');

        $masked->assertOk();

        $rows = collect($masked->json('data'))->keyBy('kind');

        self::assertNull($rows[Task::RISK_CORRECTIVE_ACTION]['title']);
        self::assertNull($rows[Task::RISK_CORRECTIVE_ACTION]['detail']);
        self::assertTrue($rows[Task::RISK_CORRECTIVE_ACTION]['masked']);
        self::assertStringNotContainsString('Al-Rayyan', $masked->getContent() ?: '');

        self::assertSame('File the Q4 return', $rows[Task::OBLIGATION_FILING]['title']);
        self::assertFalse($rows[Task::OBLIGATION_FILING]['masked']);

        // And with the grant, the words are there.
        $entitled = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ], [(int) $this->firstCompanyId()]);

        $open = $this->actingAs($entitled)->getJson('/api/v1/legal/tasks');

        self::assertSame(
            'Write to the registrar about the Al-Rayyan filing',
            collect($open->json('data'))->firstWhere('kind', Task::RISK_CORRECTIVE_ACTION)['title'],
        );
    }

    private function readerWithObligation(bool $write = false, bool $withDueDate = false): array
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = $this->linkedEntity($first, 'Mine Holdings');
        $obligation = $this->obligationFor($entity, $withDueDate ? ['due_on' => '2027-01-28'] : []);

        $permissions = $write
            ? [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]
            : [Permissions::LEGAL_VIEW];

        return [$this->userWith($permissions, [$first->id]), $obligation];
    }

    /** @return array{0: Company, 1: Company} */
    private function twoCompanies(): array
    {
        [, $first, $second] = $this->seedCompanies();

        return [$first, $second];
    }

    private function firstCompanyId(): int
    {
        return (int) Company::query()->orderBy('id')->value('id');
    }

    private function openTask(
        User $as,
        LegalObligation $obligation,
        string $title = 'File the Q4 return',
        string $kind = Task::OBLIGATION_FILING,
    ): int {
        return (int) $this->actingAs($as)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/tasks', [
                'kind' => $kind,
                'title' => $title,
            ])
            ->assertCreated()
            ->json('data.id');
    }

    /** @param array<string, mixed> $overrides */
    private function obligationFor(LegalEntity $entity, array $overrides = []): LegalObligation
    {
        if (($overrides['due_on'] ?? null) !== null) {
            $overrides['due_timezone'] ??= 'Asia/Dubai';
            $overrides['due_rule_version_id'] ??= $this->aRuleVersion($entity);
        }

        /** @var LegalObligation $obligation */
        $obligation = LegalObligation::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'period_key' => '2026-Q4',
            'period_start' => '2026-10-01',
            'period_end' => '2026-12-31',
            'trigger_key' => '',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Recorded by hand for a task API test.',
            'applicability' => 'yes',
            'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);

        return $obligation;
    }

    private function aRuleVersion(LegalEntity $entity): int
    {
        unset($entity);

        $packId = DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
            'test_only' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packVersionId = DB::table('country_pack_versions')->insertGetId([
            'country_pack_id' => $packId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruleId = DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => 'vat.return.due',
            'kind' => 'due_date',
            'title' => 'When the return is due',
            'title_ar' => 'موعد استحقاق الإقرار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'expression' => json_encode(['always' => true]),
            'expression_digest' => hash('sha256', 'task-api-fixture'),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['anchor' => 'period_end', 'offset_days' => 28]),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function linkedEntity(Company $company, string $name): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) ($company->country_code ?: 'AE'),
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'timezone' => 'Asia/Dubai',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        return $jurisdiction;
    }
}
