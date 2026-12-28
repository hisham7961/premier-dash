<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Governance;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation as O;
use App\Domain\Approvals\OnItsOwnPage;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Governance\AsksForApproval;
use App\Domain\Workforce\Governance\WorkApprovals;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\Approval;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePolicy;
use App\Providers\Legal\WaitingNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TurnsTheEnterprise;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

final class WhatWaitsForAnApprovalTest extends TestCase
{
    use RefreshDatabase;
    use TurnsTheEnterprise;
    use WorkforceWorld;

    private User $chair;

    private User $governor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_ASSIGN]);
        $this->turnTheEnterprise(true);
        $this->turnTheEnterprise(true, $this->ours);
        $this->skillsAreThere();
        $this->testsSay(true);
        // What a run does with the work that goes on is held by its own tests.
        Queue::fake();
        $this->chair = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->governor = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], [$this->books['ours']->id]);
    }

    #[Test]
    public function a_version_that_came_to_its_review_waits_for_somebody_who_did_not_write_it(): void
    {
        $version = $this->inReview();
        $line = $this->asks($this->insider, 'GET', 'approvals')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        $this->assertSame(['workforce', 'pending', ['withdraw'], false, 'you_prepared_it'], [$line['of'], $line['status'], $line['may'], $line['waits_for_you'], $line['why_not_yours']['code'] ?? null]);
        $this->asks($this->insider, 'POST', "approvals/{$line['id']}/approve", ['digest' => $line['digest']])->assertForbidden();

        $told = $this->asks($this->chair, 'GET', "approvals/{$line['id']}")->assertOk()->json('data');
        $this->assertSame([['approve', 'refuse'], 'version', 2], [$told['may'], $told['about']['kind'], $told['about']['changes'][0]['to']]);
        $this->assertStringContainsString('version 1', $told['title']);
        $this->asks($this->chair, 'POST', "approvals/{$line['id']}/approve", ['digest' => str_repeat('0', 64)])->assertStatus(409);
        $this->asks($this->chair, 'POST', "approvals/{$line['id']}/approve", ['digest' => $told['digest']])->assertOk()->assertJsonPath('data.status', 'approved');

        // It is the same decision that the page of the employee takes.
        $this->assertSame([WorkforceDeployment::APPROVED, (int) $this->chair->id], $this->pastTheDoors(static fn (): array => [$version->refresh()->state, (int) $version->deployment()->firstOrFail()->versions()->firstOrFail()->approved_by]));
        $this->asks($this->chair, 'POST', "approvals/{$line['id']}/approve", ['digest' => $told['digest']])->assertStatus(409);
    }

    #[Test]
    public function an_approval_that_is_played_again_is_refused_and_the_health_of_the_office_says_who_tried_it_how_often_and_for_which_version(): void
    {
        $this->inReview();
        $line = $this->asks($this->chair, 'GET', 'approvals')->json('data.0');
        $yes = fn (User $by, string $digest): TestResponse => $this->asks($by, 'POST', "approvals/{$line['id']}/approve", ['digest' => $digest]);
        $told = fn (): array => array_values(array_filter($this->asks($this->owner, 'GET', 'health')->assertOk()->json('data.alarms'), static fn (array $one): bool => $one['key'] === 'replayed'));

        // A page that is behind before the yes is no second use of it.
        $yes($this->chair, str_repeat('0', 64))->assertStatus(409);
        $yes($this->chair, $line['digest'])->assertOk();
        self::assertSame([], $told());

        $yes($this->chair, $line['digest'])->assertStatus(409);
        $yes($this->chair, str_repeat('1', 64))->assertStatus(409);
        $yes($this->governor, $line['digest'])->assertStatus(409);

        self::assertSame([3], array_column($told(), 'count'));
        self::assertStringEndsWith(": {$this->chair->name} for request {$line['id']}, version 1, times: 2; {$this->governor->name} for request {$line['id']}, version 1, times: 1.", $told()[0]['words']['en']);
        $this->travel(2)->days();
        self::assertSame([], $told());
    }

    #[Test]
    public function decided_on_the_page_of_the_employee_it_waits_nowhere_any_more(): void
    {
        $version = $this->inReview();
        $lock = $this->pastTheDoors(static fn (): int => $version->deployment()->firstOrFail()->lock_version);
        $this->asks($this->chair, 'POST', "versions/{$version->id}/approve", ['digest' => trim($version->digest), 'lock_version' => $lock])->assertOk();

        $this->assertSame(['approved'], Approval::query()->withoutGlobalScopes()->where('operation', 'workforce.version.approve')->pluck('status')->all());
    }

    #[Test]
    public function the_third_level_is_given_by_who_governs(): void
    {
        $version = $this->inReview(['level' => 3, 'may_begin' => ['open_task']]);
        $one = $this->asks($this->chair, 'GET', 'approvals')->json('data.0');

        $this->asks($this->chair, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertUnprocessable()->assertJsonPath('problems', ['level_is_given_by_who_governs']);
        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertOk();
        $this->assertSame('approved', $this->pastTheDoors(static fn (): string => $version->refresh()->state));
    }

    #[Test]
    public function refused_a_version_is_refused_in_the_registry_with_the_reason(): void
    {
        $version = $this->inReview();
        $one = $this->asks($this->chair, 'GET', 'approvals')->json('data.0');
        $this->asks($this->chair, 'POST', "approvals/{$one['id']}/refuse", ['digest' => $one['digest'], 'note' => 'It says too little of the source.'])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame(['refused', 'It says too little of the source.'], $this->pastTheDoors(static fn (): array => [$version->refresh()->state, $version->state_reason]));
    }

    #[Test]
    public function work_the_office_wants_a_yes_for_goes_on_with_it_and_not_with_another_aim(): void
    {
        [$employee, $order] = $this->workThatWaits();
        $one = $this->asks($this->governor, 'GET', 'approvals?of=workforce')->assertOk()->json('data.0');
        $told = $this->asks($this->governor, 'GET', "approvals/{$one['id']}")->assertJsonPath('data.about.is_the_same', true)->json('data');
        $this->assertSame(['open_task'], array_column($told['about']['acts'], 'key'));

        // Whoever it is done for does not say yes to it themselves, and holding the right makes no difference.
        $this->pastTheDoors(fn () => $order->forceFill(['on_behalf_of' => $this->governor->id])->save());
        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        $this->pastTheDoors(fn () => $order->forceFill(['on_behalf_of' => $this->insider->id])->save());

        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertOk();
        $order = $this->pastTheDoors(static fn (): WorkforceOrder => $order->refresh());
        $this->assertSame([Stage::Queued, null], [$order->stage, $order->awaits]);
        $this->assertTrue($this->covers($order, 'open_task'));
        $this->assertFalse($this->covers($order, 'plan_work'), 'A yes to one act is no yes to another.');

        $this->assertSame([], $this->board(fn (OrderBoard $board): array => $board->redirect($order, $this->person($this->insider), ['purpose' => 'To know what is lost', 'expects' => ['result' => 'One figure']], 'It was the wrong question')));
        $order = $this->pastTheDoors(static fn (): WorkforceOrder => $order->refresh());
        $this->assertFalse($this->covers($order, 'open_task'), 'The yes was to another aim.');
        $this->assertSame(Stage::NeedsApproval, $order->stage);
        $this->assertSame(['approved', 'pending'], Approval::query()->withoutGlobalScopes()->where('operation', 'workforce.work.approve')->orderBy('id')->pluck('status')->all());
    }

    #[Test]
    public function what_an_employee_asks_a_person_to_agree_to_waits_with_its_words_and_is_told_to_it_when_it_goes_on(): void
    {
        $employee = $this->employ($this->oursOffice, ['level' => 3]);
        $order = $this->order($this->oursOffice, $employee, ['stage' => 'running', 'input_digest' => str_repeat('a', 64)]);
        $asks = fn (string $what, ?WorkforceOrder $for): SkillResult => $this->inOffice($this->oursOffice, $this->insider, fn (): SkillResult => app(AsksForApproval::class)
            ->run(new SkillCall(ActingFor::employee($employee, $this->insider, $this->oursOffice, [], $for), ['what' => $what], $this->createStub(Pulse::class), $this->createStub(Purse::class))));
        $this->assertSame(AsksForApproval::NO_WORK, $asks('Leave out June', null)->why);
        $this->assertSame([SkillResult::REFUSED, 'needs_approval'], [($first = $asks('Leave out June', $order))->state, $first->why]);

        // The run ends there, and the board finds the request that was made.
        $this->assertSame([], $this->board(fn (OrderBoard $board): array => $board->move($order, Stage::NeedsApproval, Actor::employee($employee), 'needs_approval')));
        $this->assertSame(1, Approval::query()->withoutGlobalScopes()->count());
        $one = $this->asks($this->governor, 'GET', 'approvals')->json('data.0');
        $this->asks($this->governor, 'GET', "approvals/{$one['id']}")->assertJsonPath('data.about.questions.0.what', 'Leave out June')->assertJsonCount(1, 'data.about.questions');
        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertOk();

        $this->assertSame(SkillResult::DONE, $asks('Leave out June', $order)->state);
        $this->assertSame('needs_approval', $asks('Leave out May', $order)->why, 'It was asked about June alone.');
    }

    #[Test]
    public function a_yes_to_a_question_is_no_yes_to_an_act_the_office_wants_a_yes_for(): void
    {
        $rule = fn (string $act, ?int $department = null) => $this->pastTheDoors(fn () => WorkforcePolicy::query()->create(['office_id' => $this->oursOffice->id, 'act' => $act, 'department_id' => $department, 'rule' => 'approve', 'because' => 'Invented', 'set_by' => $this->owner->id, 'set_at' => now()]));
        $elsewhere = $this->pastTheDoors(fn () => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'invented', 'name_en' => 'Invented', 'name_ar' => 'مبتكر']));
        $rule('open_task');
        $rule('send_message', (int) $elsewhere->id);
        $employee = $this->employ($this->oursOffice, ['level' => 3]);
        $order = $this->order($this->oursOffice, $employee, ['stage' => 'running', 'input_digest' => str_repeat('a', 64)]);
        $this->inOffice($this->oursOffice, $this->insider, fn () => app(AsksForApproval::class)->run(new SkillCall(ActingFor::employee($employee, $this->insider, $this->oursOffice, [], $order), ['what' => 'Leave out June'], $this->createStub(Pulse::class), $this->createStub(Purse::class))));
        $stops = fn (string $why): array => $this->board(fn (OrderBoard $board): array => $board->move($order, Stage::NeedsApproval, Actor::employee($employee), $why));
        $told = function (): array {
            $id = (int) Approval::query()->withoutGlobalScopes()->pending()->sole()->id;

            return $this->asks($this->governor, 'GET', "approvals/{$id}")->assertOk()->json('data');
        };

        $this->assertSame([], $stops('needs_approval'));
        $one = $told();
        $this->assertSame([[], ['Leave out June']], [$one['about']['acts'], array_column($one['about']['questions'], 'what')]);
        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertOk();
        $order = $this->pastTheDoors(static fn (): WorkforceOrder => $order->refresh());
        $this->assertFalse($this->covers($order, 'open_task'));

        // Laid down for a rule, it asks for what a rule wants of this employee, and not of another department.
        $this->pastTheDoors(static fn () => $order->forceFill(['stage' => 'running'])->save());
        $this->assertSame([], $stops('policy_wants_approval'));
        $this->assertSame(['open_task'], array_column($told()['about']['acts'], 'key'));
    }

    #[Test]
    public function work_that_rests_on_a_permission_is_told_without_a_word_of_it_to_whoever_lacks_that(): void
    {
        $employee = $this->employ($this->oursOffice, ['level' => 3]);
        $order = $this->order($this->oursOffice, $employee, ['stage' => 'running', 'input_digest' => str_repeat('a', 64), 'needs' => [P::FINANCE_VIEW_PROFIT], 'purpose' => 'Profit was 41 percent'], $this->owner);
        $title = (string) $this->pastTheDoors(static fn () => $order->task()->withoutGlobalScopes()->value('title'));
        $this->inOffice($this->oursOffice, $this->owner, fn () => app(AsksForApproval::class)->run(new SkillCall(ActingFor::employee($employee, $this->owner, $this->oursOffice, [], $order), ['what' => 'Leave out June', 'why' => 'Profit was 41 percent'], $this->createStub(Pulse::class), $this->createStub(Purse::class))));
        $this->assertSame([], $this->board(fn (OrderBoard $board): array => $board->move($order, Stage::NeedsApproval, Actor::employee($employee), 'needs_approval')));
        $id = (int) Approval::query()->withoutGlobalScopes()->sole()->id;
        Approval::query()->withoutGlobalScopes()->whereKey($id)->update(['request_note' => 'Profit was 41 percent']);

        $answer = $this->asks($this->governor, 'GET', "approvals/{$id}")->assertOk()->assertJsonPath('data.may', [])->assertJsonPath('data.waits_for_you', false)->assertJsonPath('data.about', null)->assertJsonPath('data.why_not_yours.code', 'the_work_is_not_open_to_you');
        $lists = [$answer, $this->asks($this->governor, 'GET', 'approvals')->assertOk(), $this->asks($this->governor, 'GET', 'approvals?for=me')->assertOk()->assertJsonPath('meta.total', 0)];
        $approver = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN, P::LEGAL_VIEW], [$this->books['ours']->id]);
        $older = $this->callAs($approver, 'GET', "/api/v1/legal/approvals/{$id}")->assertOk()->assertJsonPath('data.payload', null)->assertJsonPath('data.may_decide', false);

        foreach ([...$lists, $older] as $told) {
            foreach (['41 percent', 'Leave out June', $title] as $word) {
                $this->assertStringNotContainsString($word, (string) json_encode($told->json(), JSON_UNESCAPED_UNICODE));
            }
        }

        foreach (['approve', 'refuse'] as $act) {
            $this->asks($this->governor, 'POST', "approvals/{$id}/{$act}", ['digest' => $answer->json('data.digest'), 'note' => 'Invented'])->assertForbidden();
        }

        $this->asks($this->governor, 'POST', "approvals/{$id}/withdraw", ['why' => 'Invented'])->assertForbidden();
        $holds = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]);
        $told = $this->asks($holds, 'GET', "approvals/{$id}")->assertOk()->assertJsonPath('data.may', ['approve', 'refuse'])->json('data');
        $this->assertSame([(int) $holds->id], array_values(array_diff(array_column($told['decides']['people'], 'id'), [(int) $this->owner->id])), 'Whoever it is not open to is not named as one who decides.');
        $this->assertStringContainsString('41 percent', (string) json_encode($told));
        $this->asks($holds, 'POST', "approvals/{$id}/approve", ['digest' => $told['digest']])->assertOk();
    }

    #[Test]
    public function what_changed_after_somebody_read_it_is_not_approved_as_they_read_it(): void
    {
        [, $order] = $this->workThatWaits();
        $one = $this->asks($this->governor, 'GET', 'approvals')->json('data.0');
        $this->pastTheDoors(static fn () => $order->forceFill(['input_digest' => str_repeat('b', 64)])->save());

        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/approve", ['digest' => $one['digest']])->assertStatus(409)->assertJsonPath('problems', ['state_moved']);
        $this->assertSame(Stage::NeedsApproval, $this->pastTheDoors(static fn (): Stage => $order->refresh()->stage));
    }

    #[Test]
    public function refused_work_stands_still_with_the_reason_until_something_else_is_asked(): void
    {
        [, $order] = $this->workThatWaits();
        $one = $this->asks($this->governor, 'GET', 'approvals')->json('data.0');
        $this->asks($this->governor, 'POST', "approvals/{$one['id']}/refuse", ['digest' => $one['digest'], 'note' => 'Not before the books are closed.'])->assertOk();

        $order = $this->pastTheDoors(static fn (): WorkforceOrder => $order->refresh());
        $this->assertSame([Stage::Blocked, 'its_approval_was_refused', 'Not before the books are closed.'], [$order->stage, $order->stage_reason, $order->stage_note]);
        $this->assertSame(['it_waits_for_an_approval'], $this->board(fn (OrderBoard $board): array => $board->move($order, Stage::Queued, $this->person($this->owner)->actor())));
    }

    #[Test]
    public function an_employee_says_yes_to_nothing_whoever_it_works_for(): void
    {
        $this->inReview();
        $one = Approval::query()->withoutGlobalScopes()->firstOrFail();
        $answer = app(AuthorityCeiling::class)->within([P::WORKFORCE_VIEW, P::FINANCE_VIEW], fn (): array => app(ApprovalGate::class)->approve((int) $one->id, $this->owner, (string) $one->payload_digest));

        $this->assertNull($answer[0]);
        $this->assertSame('pending', $one->refresh()->status);
    }

    #[Test]
    public function what_the_company_asks_elsewhere_is_told_here_and_answered_there(): void
    {
        $reader = $this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER], [$this->books['ours']->id]);
        $asked = (int) DB::table('approvals')->insertGetId([
            'operation' => 'strategy.guardian.change', 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id, 'payload' => '{"invented":true}', 'payload_digest' => str_repeat('a', 64),
            'status' => 'pending', 'requested_by' => $this->owner->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $line = $this->asks($reader, 'GET', 'approvals?of=strategy')->assertOk()->json('data.0');

        $this->assertSame([$asked, false, null, [], true], [$line['id'], $line['answered_here'], $line['title'], $line['may'], $line['waits_for_you']]);
        $this->assertStringStartsWith('/strategy/', $line['to']);
        $this->asks($reader, 'POST', "approvals/{$asked}/approve", ['digest' => str_repeat('a', 64)])->assertUnprocessable()->assertJsonPath('problems', ['answered_on_its_own_page']);
        // Without the right of that center it is not told at all.
        $this->asks($this->chair, 'GET', 'approvals?of=strategy')->assertJsonPath('meta.total', 0);
    }

    /** Out of the list of everything that can be asked for, so that what is added to it later is there as well. */
    #[Test]
    public function every_kind_of_request_of_a_company_its_books_and_its_group_stands_there_by_its_name(): void
    {
        $group = (int) DB::table('consolidation_groups')->insertGetId(['company_id' => $this->books['ours']->id, 'name' => 'Harbour', 'name_ar' => 'الميناء', 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $joins = fn (int $book): bool => DB::table('consolidation_group_companies')->insert(['consolidation_group_id' => $group, 'company_id' => $book, 'added_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        array_map($joins, [...CompanyAuthority::companiesBehind($this->ours->id), ...CompanyAuthority::companiesBehind($this->twoBooks->id)]);
        $asked = fn (string $operation, array $of): int => (int) DB::table('approvals')->insertGetId([
            'operation' => $operation, ...$of, 'payload' => '{"invented":true}', 'payload_digest' => str_repeat('a', 64), 'status' => 'pending',
            'requested_by' => $this->chair->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $elsewhere = array_values(array_diff(O::keys(), O::OF_THE_WORKFORCE, app(OnItsOwnPage::class)->hidden()));

        foreach ($elsewhere as $operation) {
            $asked($operation, match (true) {
                in_array($operation, O::FOR_A_GROUP, true) => ['scope_kind' => 'consolidation', 'consolidation_group_id' => $group],
                isset(WaitingNotices::ON_ITS_PAGE[$operation]) => ['scope_kind' => 'company', 'company_id' => $this->books['ours']->id],
                default => ['scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id],
            });
        }

        $list = fn (User $who, WorkforceOffice $office): Collection => collect($this->callAs($who, 'GET', "/api/v1/workforce/offices/{$office->id}/approvals?per_page=100")->assertOk()->json('data'));
        $ofTheCompany = array_values(array_diff($elsewhere, O::FOR_A_GROUP));
        $this->assertEqualsCanonicalizing($ofTheCompany, $list($this->owner, $this->oursOffice)->pluck('operation.key')->all());
        $this->assertEqualsCanonicalizing($elsewhere, ($whole = $list($this->owner, $this->groupOffice))->pluck('operation.key')->all());
        $this->assertSame([], $list($this->stranger, $this->theirsOffice)->all());

        foreach ($whole as $line) {
            $this->assertNotContains($line['operation']['key'], [$line['operation']['name'], $line['operation']['name_ar']]);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $line['operation']['name_ar']);
            $this->assertSame([false, []], [$line['answered_here'], $line['may']]);
            $this->assertStringStartsWith('/', $line['to']);
        }

        // The centers it can be narrowed to part it among them, and what a page of the business decides is of that one.
        $parted = array_map(fn (string $of): array => collect($this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->groupOffice->id}/approvals?per_page=100&of={$of}")->assertOk()->json('data'))->each(fn (array $line) => $this->assertSame($of, $line['of']))->pluck('operation.key')->all(), ['law', 'strategy', 'business', 'enterprise']);
        $this->assertEqualsCanonicalizing($elsewhere, array_merge(...$parted));
        $this->assertEqualsCanonicalizing(array_values(array_diff(array_keys(WaitingNotices::ON_ITS_PAGE), [O::TAX_SETTINGS_CHANGE])), $parted[2]);

        // Each is told to whoever holds its own permission, here and nowhere without it.
        $buys = $this->userWith([P::WORKFORCE_VIEW, P::INVENTORY_VIEW, P::DASHBOARD_VIEW, (string) O::permissionFor(O::REORDER_APPROVE)], [$this->books['ours']->id]);
        $this->assertSame([O::REORDER_APPROVE], $list($buys, $this->oursOffice)->pluck('operation.key')->intersect([O::REORDER_APPROVE, O::PLANNED_CASH_APPROVE, ...O::FOR_A_GROUP])->values()->all());
        // One about books of which the office holds only some is not told in it.
        $joins($this->books['theirs']->id);
        $this->assertEqualsCanonicalizing($ofTheCompany, $list($this->owner, $this->groupOffice)->pluck('operation.key')->all());
    }

    #[Test]
    public function what_a_group_asks_is_there_for_whoever_reaches_its_office_and_in_no_office_of_a_company(): void
    {
        $this->pastTheDoors(fn () => WorkforcePolicy::query()->create(['office_id' => $this->groupOffice->id, 'act' => 'open_task', 'rule' => 'approve', 'because' => 'Invented', 'set_by' => $this->owner->id, 'set_at' => now()]));
        $order = $this->order($this->groupOffice, $this->employ($this->groupOffice, ['level' => 3]), ['stage' => 'running']);
        $this->assertSame([], $this->board(fn (OrderBoard $board): array => $board->move($order, Stage::NeedsApproval, Actor::platform(), 'policy_wants_approval', ['acts' => ['open_task']]), $this->groupOffice));

        $list = fn (User $who, WorkforceOffice $office): TestResponse => $this->callAs($who, 'GET', "/api/v1/workforce/offices/{$office->id}/approvals");
        $list($this->owner, $this->groupOffice)->assertOk()->assertJsonPath('meta.total', 1);
        $list($this->owner, $this->oursOffice)->assertOk()->assertJsonPath('meta.total', 0);
        $list($this->stranger, $this->groupOffice)->assertNotFound();
        $id = (int) Approval::query()->withoutGlobalScopes()->value('id');
        $this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/approvals/{$id}")->assertNotFound();
        $this->callAs($this->owner, 'GET', '/api/v1/workforce/mine/approvals')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.office_id', $this->groupOffice->id);
        $this->callAs($this->owner, 'GET', '/api/v1/legal/approvals')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.legal_entity_id', null)
            ->assertJsonPath('data.0.workforce_office_id', $this->groupOffice->id);
    }

    #[Test]
    public function whoever_can_decide_is_told_once_and_nobody_else(): void
    {
        $this->inReview();
        $this->artisan('premier:workforce-governance')->assertSuccessful();
        $this->artisan('premier:workforce-governance')->assertSuccessful();

        $told = Notification::query()->where('type', 'workforce_waits')->pluck('user_id')->map(intval(...))->sort()->values()->all();
        $this->assertSame(array_values(array_unique($told)), $told, 'Nobody is told twice.');
        $this->assertSame([], array_diff([(int) $this->chair->id, (int) $this->governor->id], $told));
        $this->assertNotContains((int) $this->insider->id, $told);
        $this->assertNotContains((int) $this->stranger->id, $told);
    }

    #[Test]
    public function a_request_names_who_may_say_yes_and_what_keeps_the_reader_from_it(): void
    {
        $this->inReview(['level' => 3]);
        $id = $this->asks($this->insider, 'GET', 'approvals')->json('data.0.id');

        // The third level takes somebody who governs as well: whoever may only appoint is told so and is not offered a yes.
        $told = $this->asks($this->chair, 'GET', "approvals/{$id}")->assertOk()->json('data');
        $this->assertSame([['refuse'], ['level_is_given_by_who_governs']], [$told['may'], array_column($told['in_the_way'], 'code')]);
        $names = array_column($told['decides']['people'], 'id');
        $this->assertContains((int) $this->governor->id, $names);
        $this->assertSame([], array_intersect([(int) $this->chair->id, (int) $this->insider->id, (int) $this->stranger->id], $names));
        $this->assertSame([['workforce.appoint', 'workforce.govern'], true, 0], [array_column($told['decides']['permissions'], 'key'), $told['decides']['second_person'], $told['decides']['more']]);

        $theirs = $this->asks($this->governor, 'GET', "approvals/{$id}")->assertOk()->json('data');
        $this->assertSame([['approve', 'refuse'], []], [$theirs['may'], $theirs['in_the_way']]);
        $this->asks($this->governor, 'POST', "approvals/{$id}/refuse", ['digest' => $theirs['digest'], 'note' => 'Not now'])->assertOk()->assertJsonPath('data.decides.people', null);
    }

    #[Test]
    public function a_version_is_shown_with_its_numbers_its_test_and_everything_in_words(): void
    {
        $this->inReview();
        $id = $this->asks($this->insider, 'GET', 'approvals')->json('data.0.id');
        $about = $this->asks($this->chair, 'GET', "approvals/{$id}")->assertOk()->json('data.about');

        $this->assertSame([1, null, true, []], [$about['number'], $about['before'], $about['test']['passed'], $about['missing']]);
        $this->assertNotSame([], array_column($about['changes'], 'added'));

        // The skills of this world are invented and called by their keys.
        $changes = array_filter($about['changes'], static fn (array $one): bool => $one['what'] !== 'skills');

        foreach (array_merge(...array_column($changes, 'added'), ...array_column($changes, 'taken_away')) as $one) {
            $this->assertSame(['key', 'name', 'name_ar'], array_keys($one));
            $this->assertNotSame($one['key'], $one['name'], 'An internal key is no name.');
            $this->assertNotSame($one['name'], $one['name_ar']);
        }
    }

    /** @param  array<string, mixed>  $terms */
    private function inReview(array $terms = []): WorkforceDeploymentVersion
    {
        $this->asks($this->insider, 'POST', 'departments', ['keys' => ['finance']])->assertCreated();
        $one = $this->asks($this->insider, 'POST', 'employees', ['role' => 'financial_analyst', 'place' => ['reviewer_user_id' => $this->owner->id]])->assertCreated()->json('data');

        if ($terms !== []) {
            $this->asks($this->insider, 'PUT', 'versions/'.$one['open_version']['id'], ['lock_version' => $one['lock_version'], 'terms' => $terms])->assertOk();
        }

        foreach (['testing', 'in_review'] as $to) {
            $lock = $this->asks($this->insider, 'GET', 'deployments/'.$one['id'])->json('data.lock_version');
            $this->asks($this->insider, 'POST', "deployments/{$one['id']}/moves", ['to' => $to, 'lock_version' => $lock])->assertOk();
        }

        return $this->pastTheDoors(static fn () => WorkforceDeploymentVersion::query()->where('deployment_id', $one['id'])->firstOrFail());
    }

    /** @return array{0: WorkforceDeployment, 1: WorkforceOrder} an employee of the third level that wants to open a task in an office that asks for a yes */
    private function workThatWaits(): array
    {
        $this->pastTheDoors(fn () => WorkforcePolicy::query()->create(['office_id' => $this->oursOffice->id, 'act' => 'open_task', 'rule' => 'approve', 'because' => 'Invented', 'set_by' => $this->owner->id, 'set_at' => now()]));
        $employee = $this->employ($this->oursOffice, ['level' => 3]);
        $order = $this->order($this->oursOffice, $employee, ['stage' => 'running', 'input_digest' => str_repeat('a', 64)]);
        $this->assertSame([], $this->board(fn (OrderBoard $board): array => $board->move($order, Stage::NeedsApproval, Actor::employee($employee), 'policy_wants_approval', ['acts' => ['open_task']])));

        return [$employee, $this->pastTheDoors(static fn (): WorkforceOrder => $order->refresh())];
    }

    private function covers(WorkforceOrder $order, string $act): bool
    {
        return app(WorkApprovals::class)->covers($order, $act);
    }

    private function board(\Closure $does, ?WorkforceOffice $office = null): array
    {
        return $this->inOffice($office ?? $this->oursOffice, $this->owner, static fn (): array => $does(app(OrderBoard::class)));
    }

    private function person(User $who): ActingFor
    {
        return ActingFor::person($who, $this->oursOffice);
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
