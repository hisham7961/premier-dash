<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\People;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Work\Assignee;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** Somebody goes, a person or an employee: nothing stays on their name, and whoever it concerns reads so. */
class LeavingAnOfficeTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheWork();
        $this->layla = $this->employ($this->oursOffice);
    }

    #[Test]
    public function work_that_waits_for_the_review_of_a_colleague_goes_to_another_reviewer_before_they_leave(): void
    {
        [$goes, $person] = $this->colleague([P::WORKFORCE_REVIEW]);
        $doer = $this->reader();
        $order = $this->given($doer, ['reviewer' => Assignee::person($goes)], $this->owner);
        $this->act($doer, $order, 'finish', ['done' => 'Done, look at it'])->assertOk();
        $this->assertStands('in_review', $order);

        $told = $this->about($goes);
        $this->assertSame([1, 1, 0, ['hand_over']], [$told['open_orders'], $told['to_review'], $told['in_hand'], $told['may']]);
        $this->leaves($person, $this->insider)->assertUnprocessable()->assertJsonPath('problems', ['work_is_open_on_their_name']);

        // Whoever did the work or asked for it does not review it, whoever they were named by.
        $this->hands($person, ['reviews' => 'u'.$doer->id])->assertOk()->assertJsonPath('data.handed', 0)->assertJsonPath('data.left.0.why.0.code', 'the_reviewer_did_the_work');
        $this->hands($person, ['reviews' => 'u'.$this->insider->id])->assertOk()->assertJsonPath('data', ['handed' => 1, 'left' => []]);
        $this->assertStands('in_review', $order);
        $this->leaves($person, $this->insider)->assertOk();

        $this->act($doer, $order, 'finish', ['done' => 'Me'])->assertForbidden();
        $this->act($this->insider, $order, 'finish', ['done' => 'Right'])->assertOk();
        $this->assertStands('closed', $order);
    }

    #[Test]
    public function what_an_employee_is_to_review_goes_to_another_one_before_it_retires(): void
    {
        $other = $this->employ($this->oursOffice, as: ['name_en' => 'Other', 'name_ar' => 'آخر']);
        $third = $this->employ($this->oursOffice, as: ['name_en' => 'Third', 'name_ar' => 'ثالث']);
        $order = $this->given($other, ['reviewer' => Assignee::employee($this->layla)], $this->owner);
        $at = "deployments/{$this->layla->id}";
        $retire = fn (): TestResponse => $this->asks($this->owner, 'POST', "{$at}/moves", ['lock_version' => $this->fresh($this->layla)->lock_version, 'to' => 'retired', 'reason' => 'Another role']);

        $this->assertSame([1, 0, 1], array_values(array_intersect_key($this->asks($this->owner, 'GET', $at)->json('data'), ['open_orders' => 1, 'in_hand' => 1, 'to_review' => 1])));
        $retire()->assertUnprocessable()->assertJsonPath('problems', ['work_is_in_hand']);
        $this->asks($this->owner, 'POST', "{$at}/hand-over", ['to' => 'd'.$third->id, 'done' => 'Nothing yet'])->assertOk()->assertJsonPath('data.handed', 1);
        $this->assertSame([(int) $third->id, (int) $other->id], [$this->now($order)->reviewer_deployment_id, $this->now($order)->deployment_id]);
        $retire()->assertOk();
    }

    #[Test]
    public function one_piece_of_work_is_counted_once_and_what_stayed_in_one_respect_was_not_handed_over(): void
    {
        [$goes, $person] = $this->colleague([P::WORKFORCE_ASSIGN]);
        $this->given($goes, by: $goes);
        $this->hands($person, ['to' => 'u'.$this->insider->id])->assertOk()->assertJsonPath('data.handed', 0)
            ->assertJsonPath('data.left.0.why.0.code', 'name_who_answers')->assertJsonCount(1, 'data.left');
        $this->assertSame([0, 1], [$this->about($goes)['in_hand'], $this->about($goes)['open_orders']]);

        $this->given($goes, by: $goes);
        $this->hands($person, ['to' => 'u'.$this->insider->id, 'answers' => $this->insider->id])->assertOk()->assertJsonPath('data', ['handed' => 2, 'left' => []]);
    }

    #[Test]
    public function whoever_is_past_their_last_day_manages_and_answers_no_longer_and_hands_it_over_in_one_act(): void
    {
        [$goes, $person] = $this->colleague([], ['until_on' => now()->addDays(5)->toDateString()]);
        $this->pastTheDoors(fn () => $this->layla->update(['manager_user_id' => $goes->id, 'reviewer_user_id' => $this->insider->id, 'responsible_user_id' => $goes->id]));
        $this->assertSame([[], true], [$this->asks($this->owner, 'GET', 'organisation')->json('data.empty'), $this->isAtWork()]);

        $this->travel(10)->days();
        $tree = $this->asks($this->owner, 'GET', 'organisation')->assertOk()->json('data');
        $this->assertSame(['manager_is_gone', 'nobody_answers'], array_column($tree['empty'], 'what'));
        $node = array_column($tree['nodes'], null, 'id')['u'.$goes->id];
        $this->assertSame([false, true], [$node['reaches_the_office'], $node['has_left']]);
        $this->assertFalse($this->isAtWork());
        $this->assertSame('nobody_answers_for_it', $this->asks($this->owner, 'GET', "deployments/{$this->layla->id}")->json('data.held_back.0.code'));
        // Nobody is put under somebody whose last day is over, and nobody hands over to them.
        $this->asks($this->owner, 'PUT', "deployments/{$this->layla->id}/place", ['lock_version' => $this->fresh($this->layla)->lock_version, 'manager_user_id' => $goes->id])->assertUnprocessable()->assertJsonPath('problems.0', 'person_is_not_here');

        $told = $this->about($goes)['colleague'];
        $this->assertSame([false, ['leave']], [$told['here'], $told['may']]);
        $this->leaves($person)->assertUnprocessable()->assertJsonPath('problems', ['somebody_has_to_take_over']);
        $this->leaves($person, $this->insider)->assertUnprocessable()->assertJsonPath('problems', ['successor_cannot_take_over']);
        $this->leaves($person, $this->owner)->assertOk()->assertJsonPath('data.until_on', $told['until_on'])->assertJsonPath('data.may', []);
        $this->assertSame([[], true], [$this->asks($this->owner, 'GET', 'organisation')->json('data.empty'), $this->isAtWork()]);
        $this->leaves($person, $this->owner)->assertUnprocessable()->assertJsonPath('problems', ['has_left']);
    }

    #[Test]
    public function an_employee_whose_manager_reviewer_or_answering_person_changed_reads_who_did_it_and_what_it_came_of(): void
    {
        [$goes, $person] = $this->colleague();
        $lead = $this->employ($this->oursOffice, as: ['name_en' => 'Lead', 'name_ar' => 'قائدة']);
        $heir = $this->employ($this->oursOffice, as: ['name_en' => 'Heir', 'name_ar' => 'وريثة']);
        $this->pastTheDoors(function () use ($goes, $lead): void {
            $this->layla->update(['manager_user_id' => $goes->id, 'responsible_user_id' => $goes->id, 'reviewer_deployment_id' => $lead->id]);
            WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية', 'position' => 1, 'lead_deployment_id' => $lead->id]);
        });

        $this->leaves($person, $this->insider)->assertOk();
        $this->assertSame([['deployment.placed', 'u'.$this->owner->id, true, false, true, 'person_left', null]], $this->placed($this->layla));

        $this->asks($this->owner, 'POST', "deployments/{$lead->id}/moves", ['lock_version' => $this->fresh($lead)->lock_version, 'to' => 'retired', 'reason' => 'Her own reason', 'successor_deployment_id' => $heir->id])->assertOk();
        // The reason was given for the one who retired, and is told of nobody else.
        $this->assertSame(['deployment.placed', 'u'.$this->owner->id, false, true, false, 'employee_retired', null], $this->placed($this->layla)[0]);
        $leads = $this->asks($this->owner, 'GET', "deployments/{$heir->id}/history")->json('data.0');
        $this->assertSame([true, 'employee_retired', 'Finance', null], [$leads['facts']['leads'], $leads['facts']['why'], $leads['department']['name'], $leads['department_from']]);
    }

    #[Test]
    public function an_assistant_works_for_its_person_alone_and_ends_with_them(): void
    {
        [$goes, $person] = $this->colleague([P::WORKFORCE_ASSIGN]);
        $assistant = $this->employ($this->oursOffice, as: ['kind' => 'personal', 'for_user_id' => $goes->id, 'name_en' => 'Helper', 'name_ar' => 'مساعدة']);
        $this->pastTheDoors(static fn () => $assistant->update(['responsible_user_id' => $goes->id]));
        $order = $this->given($assistant, by: $this->owner);
        $this->assertSame([[], ['d'.$assistant->id], 1], [$this->about($goes)['answers_for'], array_column($this->about($goes)['assistants'], 'id'), $this->about($goes)['in_hand']]);

        // What it has in hand is work of its person, and goes first. Nobody takes over the assistant itself.
        $this->leaves($person)->assertUnprocessable()->assertJsonPath('problems', ['work_is_open_on_their_name']);
        $this->hands($person, ['to' => 'd'.$this->layla->id, 'answers' => $this->insider->id])->assertOk()->assertJsonPath('data', ['handed' => 1, 'left' => []]);
        $this->assertSame((int) $this->layla->id, $this->now($order)->deployment_id);
        $this->leaves($person)->assertOk()->assertJsonPath('data.assistants', []);

        $told = $this->asks($this->owner, 'GET', "deployments/{$assistant->id}")->json('data');
        $this->assertSame(['retired', 'The person it worked for left this office.', $goes->id], [$told['state'], $told['state_reason'], $told['responsible']['id']]);
        $stage = $this->asks($this->owner, 'GET', "deployments/{$assistant->id}/history")->json('data.0');
        $this->assertSame(['retired', 'its_person_left', null], [$stage['facts']['to'], $stage['facts']['why'], $stage['said']]);
        $this->assertNull($this->giveWork($this->fresh($assistant), [], $this->insider)->order);
    }

    #[Test]
    public function an_assistant_rests_once_its_person_no_longer_reaches_the_office_whoever_answers_for_it(): void
    {
        [$goes] = $this->colleague();
        $assistant = $this->employ($this->oursOffice, as: ['kind' => 'personal', 'for_user_id' => $goes->id, 'name_en' => 'Helper', 'name_ar' => 'مساعدة']);
        $this->pastTheDoors(fn () => $assistant->update(['responsible_user_id' => $this->insider->id]));
        $this->assertTrue($this->isAtWork($assistant));

        $goes->companyAccess()->delete();
        $this->assertFalse($this->isAtWork($assistant));
        $this->assertNull($this->giveWork($this->fresh($assistant), [], $this->insider)->order);
        $this->artisan('premier:workforce-staff')->assertSuccessful();
        $this->assertSame(['suspended', 'its_person_is_not_here'], [$this->fresh($assistant)->state, $this->fresh($assistant)->state_reason]);
        $this->assertSame('active', $this->fresh($this->layla)->state);
    }

    #[Test]
    public function whoever_begins_later_is_told_so_and_is_offered_what_can_be_done(): void
    {
        [$comes, $person] = $this->colleague([], ['from_on' => now()->addDays(20)->toDateString()]);
        $told = $this->about($comes);
        $this->assertSame([false, true, ['change'], []], [$told['colleague']['here'], $told['colleague']['begins_later'], $told['colleague']['may'], $told['may']]);
        $this->asks($this->owner, 'PUT', "people/{$person}", ['lock_version' => $told['colleague']['lock_version'], 'title_en' => 'Clerk'])->assertOk();

        $this->travel(21)->days();
        $told = $this->about($comes)['colleague'];
        $this->assertSame([true, false, ['change', 'leave']], [$told['here'], $told['begins_later'], $told['may']]);
        $this->leaves($person)->assertOk();
        $this->travel(2)->days();
        $this->assertSame([['take_in'], []], [$this->about($comes)['may'], $this->about($comes)['colleague']['may']]);
    }

    /** @return array{0: User, 1: int} somebody who is a colleague of the office, and the number of their place */
    private function colleague(array $permissions = [], array $with = []): array
    {
        $person = $this->reader($permissions);

        return [$person, $this->asks($this->owner, 'POST', 'people', ['user_id' => $person->id, 'part' => 'member', ...$with])->assertCreated()->json('data.id')];
    }

    private function reader(array $permissions = []): User
    {
        return $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, ...$permissions], [$this->books['ours']->id]);
    }

    /** @return array<string, mixed> */
    private function about(User $person): array
    {
        return $this->asks($this->owner, 'GET', "colleagues/{$person->id}")->assertOk()->json('data');
    }

    private function leaves(int $person, ?User $successor = null): TestResponse
    {
        return $this->asks($this->owner, 'POST', "people/{$person}/leave", ['lock_version' => $this->asks($this->owner, 'GET', "people/{$person}")->json('data.lock_version'), 'successor_user_id' => $successor?->id]);
    }

    private function hands(int $person, array $to): TestResponse
    {
        return $this->asks($this->owner, 'POST', "people/{$person}/hand-over", $to + ['done' => 'Half of it']);
    }

    private function act(User $who, WorkforceOrder $order, string $act, array $with = []): TestResponse
    {
        return $this->asks($who, 'POST', "orders/{$order->id}/{$act}", $with + ['seen' => $this->now($order)->lock_version]);
    }

    /** @return list<array<int, mixed>> each time its place changed, the latest first */
    private function placed(WorkforceDeployment $one): array
    {
        return array_map(static fn (array $row): array => [$row['type'], $row['who']['id'], $row['facts']['manager_changed'], $row['facts']['reviewer_changed'], $row['facts']['responsible_changed'], $row['facts']['why'] ?? null, $row['said']],
            $this->asks($this->owner, 'GET', "deployments/{$one->id}/history")->assertOk()->json('data'));
    }

    private function fresh(WorkforceDeployment $one): WorkforceDeployment
    {
        return $this->pastTheDoors(static fn (): WorkforceDeployment => WorkforceDeployment::query()->findOrFail($one->id));
    }

    private function isAtWork(?WorkforceDeployment $one = null): bool
    {
        return $this->pastTheDoors(fn (): bool => $this->fresh($one ?? $this->layla)->isAtWork());
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
