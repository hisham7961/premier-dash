<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\People;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\Officers;
use App\Domain\Workforce\Work\MadeRecords;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerRun;
use App\Models\StrategyDecision;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyPlan;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceEventReason;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceSkillUse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyRecords\Cso;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** What the page of an employee and of a colleague is made of, each part with its own address and right. */
class PageOfAnEmployeeTest extends TestCase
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
    public function its_history_says_what_was_done_by_whom_and_why(): void
    {
        $at = "deployments/{$this->layla->id}";
        $this->asks($this->owner, 'POST', "{$at}/moves", ['to' => 'suspended', 'lock_version' => $this->fresh()->lock_version, 'reason' => 'The season is over'])->assertOk();
        $this->asks($this->owner, 'PUT', "{$at}/place", ['lock_version' => $this->fresh()->lock_version, 'manager_user_id' => $this->insider->id, 'reviewer_user_id' => $this->owner->id, 'department_id' => $this->department()->id, 'reason' => 'She knows the books'])->assertOk();
        $told = $this->asks($this->insider, 'GET', "{$at}/history")->assertOk()->json('data');

        $this->assertSame([['deployment.placed', 'She knows the books', 'u'.$this->owner->id], ['deployment.stage', 'The season is over', 'u'.$this->owner->id]],
            array_map(static fn (array $one): array => [$one['type'], $one['said'], $one['who']['id']], array_slice($told, 0, 2)));
        $this->assertSame('suspended', $told[1]['facts']['to']);
        $before = $told[0]['seq'];
        $this->assertSame('deployment.stage', $this->asks($this->insider, 'GET', "{$at}/history?before={$before}")->json('data.0.type'));

        $this->asks($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'GET', "{$at}/history")->assertForbidden();
        $this->asks($this->stranger, 'GET', "{$at}/history")->assertNotFound();
        $theirs = $this->employ($this->theirsOffice);
        $this->asks($this->insider, 'GET', "deployments/{$theirs->id}/history")->assertNotFound();
    }

    #[Test]
    public function why_something_was_done_is_never_written_over(): void
    {
        $this->asks($this->owner, 'POST', "deployments/{$this->layla->id}/moves", ['to' => 'suspended', 'lock_version' => $this->fresh()->lock_version, 'reason' => 'The season is over'])->assertOk();
        $said = $this->pastTheDoors(static fn (): WorkforceEventReason => WorkforceEventReason::query()->firstOrFail());

        $this->expectException(QueryException::class);
        DB::table('workforce_event_reasons')->where('id', $said->id)->update(['said' => 'Something else']);
    }

    #[Test]
    public function a_promotion_says_first_what_it_changes_and_then_changes_it_with_its_reason(): void
    {
        $finance = $this->department();
        $this->pastTheDoors(fn () => $this->layla->update(['department_id' => $finance->id]));
        $level = (int) $this->fresh()->level;
        $asked = $this->asks($this->owner, 'GET', "deployments/{$this->layla->id}/moves?to=promotion&title_en=Head%20of%20finance&title_ar=رئيسة%20المالية&leads=1&level=".($level + 1))->assertOk()->json('data');
        $this->assertSame([], $asked['problems']);
        $this->assertEqualsCanonicalizing(['title', 'leads', 'next_level'], array_intersect(array_column($asked['changes'], 'what'), ['title', 'leads', 'next_level']));
        $this->assertNotSame('Head of finance', $this->fresh()->employee->title_en);

        $with = ['lock_version' => $this->fresh()->lock_version, 'title_en' => 'Head of finance', 'title_ar' => 'رئيسة المالية', 'leads' => true, 'level' => $level + 1];
        $this->asks($this->owner, 'POST', "deployments/{$this->layla->id}/promotion", $with)->assertUnprocessable();
        $this->asks($this->owner, 'POST', "deployments/{$this->layla->id}/promotion", $with + ['reason' => 'A year of clean closings'])->assertOk()->assertJsonPath('data.title', 'Head of finance');

        $this->assertSame((int) $this->layla->id, (int) $this->pastTheDoors(static fn () => $finance->refresh()->lead_deployment_id));
        // More freedom is a new version of the terms, which begins only when it was agreed to; until then nothing is freer.
        $this->assertSame([$level, $level + 1], [(int) $this->fresh()->level, (int) $this->pastTheDoors(fn () => WorkforceDeploymentVersion::query()->where('deployment_id', $this->layla->id)->orderByDesc('number')->firstOrFail())->terms['level']]);
        $this->assertContains('A year of clean closings', array_column($this->asks($this->insider, 'GET', "deployments/{$this->layla->id}/history")->json('data'), 'said'));

        $this->asks($this->owner, 'POST', "deployments/{$this->layla->id}/promotion", ['lock_version' => $this->fresh()->lock_version, 'reason' => 'Nothing'])->assertUnprocessable()->assertJsonPath('problems', ['say_what_changes']);
        $this->asks($this->insider, 'POST', "deployments/{$this->layla->id}/promotion", ['lock_version' => 1, 'reason' => 'Mine', 'title_en' => 'X', 'title_ar' => 'س'])->assertForbidden();
    }

    #[Test]
    public function each_kind_of_promotion_and_a_return_keeps_its_own_reason_in_the_history(): void
    {
        $finance = $this->department();
        $this->pastTheDoors(fn () => $this->layla->update(['department_id' => $finance->id]));
        $promote = fn (array $with): TestResponse => $this->asks($this->owner, 'POST', "deployments/{$this->layla->id}/promotion", ['lock_version' => $this->fresh()->lock_version, ...$with]);
        $move = fn (string $to, string $why): TestResponse => $this->asks($this->owner, 'POST', "deployments/{$this->layla->id}/moves", ['lock_version' => $this->fresh()->lock_version, 'to' => $to, 'reason' => $why]);
        $title = $this->pastTheDoors(fn (): string => $this->fresh()->employee->title_en);

        $promote(['leads' => true, 'title_en' => $title, 'reason' => 'She leads already in all but name'])->assertOk();
        $promote(['leads' => true, 'title_en' => $title, 'reason' => 'Again'])->assertUnprocessable()->assertJsonPath('problems', ['say_what_changes']);
        $promote(['level' => (int) $this->fresh()->level + 1, 'reason' => 'Careful for a year'])->assertOk();
        $promote(['title_en' => 'Head of finance', 'title_ar' => 'رئيسة المالية', 'reason' => 'The name of what she does'])->assertOk();
        $move('retired', 'The season is over')->assertOk();
        $move('draft', 'The audit begins')->assertOk();

        $told = $this->asks($this->owner, 'GET', "deployments/{$this->layla->id}/history")->assertOk()->json('data');
        $this->assertSame([
            ['deployment.stage', 'The audit begins'], ['deployment.stage', 'The season is over'], ['deployment.renamed', 'The name of what she does'],
            ['version.stage', 'Careful for a year'], ['deployment.placed', 'She leads already in all but name'],
        ], array_map(static fn (array $one): array => [$one['type'], $one['said']], $told));
        $this->assertSame([true, 'Finance', null], [$told[4]['facts']['leads'], $told[4]['department']['name'], $told[4]['department_from']]);
    }

    #[Test]
    public function another_place_is_told_by_what_of_it_changed(): void
    {
        $place = fn (array $to): array => $this->asks($this->owner, 'PUT', "deployments/{$this->layla->id}/place", ['lock_version' => $this->fresh()->lock_version, ...$to])->assertOk()
            ->json('data.id') === $this->layla->id ? $this->asks($this->owner, 'GET', "deployments/{$this->layla->id}/history")->json('data.0') : [];
        $changed = static fn (array $one): array => array_keys(array_filter(array_intersect_key($one['facts'], ['manager_changed' => 1, 'reviewer_changed' => 1, 'responsible_changed' => 1, 'days_changed' => 1])));
        $finance = $this->department();

        $told = $place(['department_id' => $finance->id, 'reviewer_user_id' => $this->insider->id]);
        $this->assertSame([['reviewer_changed'], 'Finance', null], [$changed($told), $told['department']['name'], $told['department_from']]);

        foreach (['responsible_changed' => ['responsible_user_id' => $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id])->id], 'days_changed' => ['until_on' => now()->addMonth()->toDateString()], 'manager_changed' => ['manager_user_id' => $this->owner->id]] as $what => $to) {
            $told = $place($to);
            $this->assertSame([[$what], null, null], [$changed($told), $told['department'], $told['department_from']]);
        }

        // Whoever leads a department and goes to another reads where from, where to, and that it leads no longer.
        $tax = $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'tax', 'name_en' => 'Tax', 'name_ar' => 'الضرائب', 'position' => 2])->refresh());
        $this->pastTheDoors(fn () => $finance->update(['lead_deployment_id' => $this->layla->id]));
        $told = $place(['department_id' => $tax->id]);
        $this->assertSame([[], 'Finance', 'Tax', false], [$changed($told), $told['department_from']['name'], $told['department']['name'], $told['facts']['leads']]);
    }

    #[Test]
    public function a_shared_employee_is_told_in_each_office_by_what_it_is_there(): void
    {
        $one = WorkforceEmployee::query()->create(['kind' => 'shared', 'created_by' => $this->owner->id, 'name_en' => 'Salma', 'name_ar' => 'سلمى', 'title_en' => 'Analyst', 'title_ar' => 'محللة']);
        $this->layla = $this->employ($this->oursOffice, employee: $one);
        $there = $this->employ($this->twoBooksOffice, employee: $one);
        $this->pastTheDoors(fn () => $this->layla->employee()->firstOrFail()->update(['title_en' => 'Bookkeeper', 'title_ar' => 'محاسبة']));
        $this->given($this->layla);
        $here = $this->asks($this->owner, 'GET', "deployments/{$this->layla->id}")->assertOk()->json('data');
        $other = $this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->twoBooksOffice->id}/deployments/{$there->id}")->assertOk()->json('data');

        // One face and one name; the place, the state and what it does are each office's own.
        $this->assertSame([$here['employee_id'], 'Bookkeeper'], [$other['employee_id'], $other['title']]);
        $this->assertNotSame($here['id'], $other['id']);
        $this->assertSame([], $this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->twoBooksOffice->id}/orders?who=d{$there->id}")->assertOk()->json('data'));
        // The one of the other office is not reached through this one, not even by the owner of both.
        $this->asks($this->owner, 'GET', "deployments/{$there->id}")->assertNotFound();
        $this->asks($this->owner, 'GET', "deployments/{$there->id}/history")->assertNotFound();
    }

    #[Test]
    public function the_officer_is_told_as_its_own_center_tells_it_and_only_to_whoever_may_open_that_center(): void
    {
        $company = $this->ours;
        $officer = $this->officer(Officers::STRATEGY);
        app(Cso::class)->makeFor($company, $this->owner);
        $reader = $this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $part = $this->asks($reader, 'GET', "deployments/{$officer->id}/officer")->assertOk()->json('data.companies.0');
        $center = $this->callAs($reader, 'GET', "/api/v1/strategy/companies/{$company->id}/officer")->assertOk()->json('data');

        $this->assertSame([$center['officer']['state'] ?? $center['state'], $center['officer']['pause'] ?? $center['pause'] ?? null], [$part['state'], $part['pause']]);
        $this->assertSame(1, count($part['runs']));
        $this->assertSame('/strategy/officer?entity='.$company->id, $part['to']);

        $closed = $this->asks($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), 'GET', "deployments/{$officer->id}/officer")->assertOk()->json('data.companies.0');
        $this->assertSame('not_permitted', $closed['why']);
        $this->assertArrayNotHasKey('runs', $closed);
        $this->asks($reader, 'GET', "deployments/{$this->layla->id}/officer")->assertUnprocessable()->assertJsonPath('problems', ['this_is_no_officer']);
    }

    #[Test]
    public function the_officer_of_the_law_shows_the_runs_of_its_own_page(): void
    {
        $company = $this->ours;
        $officer = $this->officer(Officers::LEGAL);
        $reader = $this->userWith([P::WORKFORCE_VIEW, P::LEGAL_VIEW], [$this->books['ours']->id]);
        $this->assertSame('no_leave', $this->asks($reader, 'GET', "deployments/{$officer->id}/officer")->json('data.companies.0.state'));

        app(LegalEntityContext::class)->runOnly((int) $company->id, fn () => LegalOfficerRun::query()->create([
            'legal_entity_id' => $company->id, 'slot' => 'asked:1', 'cause' => LegalOfficerRun::ASKED, 'state' => LegalOfficerRun::RUNNING,
            'profile' => 'fixture', 'operations' => ['research_the_law'], 'seen_at' => now(), 'granted_by' => $this->owner->id, 'started_at' => now(),
        ]));
        $runs = $this->asks($reader, 'GET', "deployments/{$officer->id}/officer")->assertOk()->json('data.companies.0.runs');
        $center = $this->callAs($reader, 'GET', "/api/v1/legal/entities/{$company->id}/officer/runs")->assertOk()->json('data');

        $this->assertSame([[$center[0]['id'], $center[0]['state']['code'], $center[0]['to']]], array_map(static fn (array $one): array => [$one['id'], $one['state'], $one['to']], $runs));
    }

    #[Test]
    public function an_office_that_opens_has_a_place_for_each_officer_and_one_that_was_retired_stays_so(): void
    {
        $company = $this->legalEntity(null, ['name' => 'Fresh Shop', 'name_ar' => 'متجر جديد', 'country_code' => 'KW']);
        $this->letInto($this->owner, $company);
        app(LegalEntityContext::class)->runOnly((int) $company->id, function () use ($company): void {
            LegalOfficerMandate::query()->create(['legal_entity_id' => $company->id, 'enabled' => true, 'operations' => ['research_the_law'], 'granted_by' => $this->owner->id, 'granted_at' => now()]);
            StrategyOfficerRun::query()->create(['legal_entity_id' => $company->id, 'on_day' => '2027-01-01', 'state' => 'ended', 'ended_at' => now()]);
        });
        $this->callAs($this->owner, 'POST', '/api/v1/workforce/center/offices', ['legal_entities' => [$company->id]])->assertCreated();
        $office = (int) $this->pastTheDoors(static fn () => WorkforceOffice::query()->where('legal_entity_id', $company->id)->value('id'));
        $here = fn (): array => $this->pastTheDoors(static fn (): array => WorkforceDeployment::query()->where('office_id', $office)->with('employee')->get()->mapWithKeys(static fn (WorkforceDeployment $one): array => [$one->employee->officer => $one->state])->all());

        $this->assertEqualsCanonicalizing([Officers::LEGAL, Officers::STRATEGY], array_keys($here()));
        // A place is a draft: nothing was set to work and no one spoke in the name of an officer.
        $this->assertSame(['draft'], array_values(array_unique($here())));

        $this->putOffice($this->pastTheDoors(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail($office)), WorkforceOffice::ON);
        $one = $this->pastTheDoors(static fn (): WorkforceDeployment => WorkforceDeployment::query()->where('office_id', $office)->firstOrFail());
        $this->callAs($this->owner, 'POST', "/api/v1/workforce/offices/{$office}/deployments/{$one->id}/moves", ['to' => 'retired', 'reason' => 'Not needed', 'lock_version' => $one->lock_version])->assertOk();
        app(Officers::class)->takeTheirPlace($this->pastTheDoors(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail($office)), $this->owner);
        $this->assertCount(2, $this->pastTheDoors(static fn (): array => WorkforceDeployment::query()->where('office_id', $office)->get()->all()));
    }

    #[Test]
    public function work_is_handed_over_while_something_runs_and_nothing_is_lost(): void
    {
        $marks = $this->employ($this->oursOffice, as: ['name_en' => 'Mark', 'name_ar' => 'مارك']);
        $waits = $this->given($this->layla);
        $runs = $this->take($this->given($this->layla, ['title' => 'Count the stock']));
        $this->runs = true;
        $told = $this->asks($this->insider, 'POST', "deployments/{$this->layla->id}/hand-over", ['to' => 'd'.$marks->id, 'done' => 'Half of the shelves', 'open' => 'The rest'])->assertOk()->json('data');

        $this->assertSame([2, []], [$told['handed'], $told['left']]);
        $this->assertSame([(int) $marks->id, 'queued'], [(int) $this->now($waits)->task->assigned_deployment_id, $this->now($waits)->stage->value]);
        // What runs comes to a safe place first; it is never cut off in the middle.
        $this->assertContains($this->now($runs)->stage, [Stage::Stopping, Stage::Paused, Stage::Queued]);
        $this->asks($this->insider, 'POST', "deployments/{$this->layla->id}/hand-over", ['to' => 'd'.$this->layla->id, 'done' => 'x'])->assertUnprocessable()->assertJsonPath('problems', ['successor_is_not_here']);
        $this->asks($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), 'POST', "deployments/{$this->layla->id}/hand-over", ['done' => 'x'])->assertForbidden();
    }

    #[Test]
    public function a_colleague_who_lost_the_company_is_told_so_and_their_work_goes_to_another(): void
    {
        $gone = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], [$this->books['ours']->id]);
        $as = $this->pastTheDoors(fn (): WorkforcePerson => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $gone->id, 'part' => 'member', 'title_en' => 'Buyer', 'title_ar' => 'مشترية']));
        $theirs = $this->given($gone, by: $this->owner);
        $answered = $this->given($this->layla, by: $gone);
        $this->assertTrue($this->asks($this->insider, 'GET', "colleagues/{$gone->id}")->assertOk()->json('data.reaches_the_office'));

        DB::table('user_company_access')->where('user_id', $gone->id)->delete();
        $told = $this->asks($this->insider, 'GET', "colleagues/{$gone->id}")->assertOk()->json('data');
        $this->assertSame([false, 1, 1, 'Buyer'], [$told['reaches_the_office'], $told['in_hand'], $told['answered_for'], $told['who']['title']]);
        $this->asks($gone, 'GET', "colleagues/{$gone->id}")->assertNotFound();

        $this->asks($this->insider, 'POST', "people/{$as->id}/hand-over", ['to' => 'd'.$this->layla->id, 'answers' => $this->owner->id, 'done' => 'Nothing yet'])->assertOk()->assertJsonPath('data.left', []);
        $this->assertSame([(int) $this->layla->id, (int) $this->owner->id], [(int) $this->now($theirs)->task->assigned_deployment_id, (int) $this->now($answered)->responsible_user_id]);
        $this->assertSame([0, 0], array_values(array_intersect_key($this->asks($this->insider, 'GET', "colleagues/{$gone->id}")->json('data'), ['in_hand' => 1, 'answered_for' => 1])));
    }

    #[Test]
    public function a_colleague_is_found_by_the_number_of_their_account_and_what_they_may_approve_says_why_not(): void
    {
        $told = $this->asks($this->insider, 'GET', "colleagues/{$this->insider->id}")->assertOk()->json('data');
        $this->assertSame([true, null, true], [$told['is_you'], $told['colleague'], $told['reaches_the_office']]);
        $this->assertContains('without_the_permission', array_column($told['may_approve'], 'why'));
        $this->assertSame([true], array_values(array_unique(array_column($this->asks($this->owner, 'GET', "colleagues/{$this->owner->id}")->json('data.may_approve'), 'may'))));
        // What another person may approve is for whoever settles that, and no one else.
        $this->assertNull($this->asks($this->insider, 'GET', "colleagues/{$this->owner->id}")->assertOk()->json('data.may_approve'));
        $this->asks($this->insider, 'GET', "colleagues/{$this->stranger->id}")->assertNotFound();
        $this->asks($this->insider, 'GET', 'colleagues/99999999')->assertNotFound();
    }

    #[Test]
    public function the_older_centers_are_told_who_stands_behind_what_they_show_and_only_from_offices_that_are_open(): void
    {
        $company = $this->ours;
        $officer = $this->officer(Officers::LEGAL);
        $task = $this->legalTask();
        $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $who = fn (User $reader, string $kind, string|int $which): array => array_column($this->callAs($reader, 'GET', "/api/v1/workforce/mine/who-works-on?kind={$kind}&which={$which}&entity={$company->id}")->assertOk()->json('data'), 'id');

        $this->assertSame(['d'.$officer->id], $who($this->insider, 'officer', Officers::LEGAL));
        $this->assertSame(['d'.$this->layla->id], $who($this->insider, 'task', $task->id));
        $this->assertSame([[], []], [$who($this->stranger, 'officer', Officers::LEGAL), $who($this->stranger, 'task', $task->id)]);

        $decision = app(LegalEntityContext::class)->runOnly((int) $company->id, fn (): int => (int) StrategyDecision::query()->create(['legal_entity_id' => $company->id, 'kind' => 'other', 'question' => 'Invented', 'language' => 'en', 'state' => 'draft', 'asked_by' => $this->owner->id])->id);
        $this->pastTheDoors(static fn () => Task::query()->withoutGlobalScopes()->whereKey($task->id)->update(['subject_type' => (new StrategyDecision)->getMorphClass(), 'subject_id' => $decision]));
        $this->assertSame(['d'.$this->layla->id], $who($this->insider, 'decision', $decision));
    }

    #[Test]
    public function an_officer_with_a_place_in_two_offices_is_named_with_both(): void
    {
        $this->officer(Officers::STRATEGY);
        $this->officer(Officers::STRATEGY, $this->twoBooksOffice);
        $reader = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id, $this->books['theirs']->id]);

        $told = $this->callAs($reader, 'GET', '/api/v1/workforce/mine/who-works-on?kind=officer&which='.Officers::STRATEGY)->assertOk()->json('data');
        $this->assertCount(2, array_unique(array_column(array_column($told, 'office'), 'name')));
    }

    #[Test]
    public function who_stands_behind_a_task_or_a_decision_is_told_to_whoever_may_open_it(): void
    {
        $company = $this->ours;
        $task = $this->legalTask();
        $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $decision = app(LegalEntityContext::class)->runOnly((int) $company->id, fn (): int => (int) StrategyDecision::query()->create(['legal_entity_id' => $company->id, 'kind' => 'other', 'question' => 'Invented', 'language' => 'en', 'state' => 'draft', 'asked_by' => $this->owner->id])->id);
        $this->pastTheDoors(fn () => WorkforceSkillUse::query()->create(['office_id' => $this->oursOffice->id, 'skill_key' => 'propose_decision', 'version' => 1, 'on_behalf_of' => $this->owner->id, 'deployment_id' => $this->layla->id, 'state' => 'done', 'took_ms' => 1,
            'asked' => 'a decision', 'sources' => [], 'made' => [['kind' => 'strategy_decision', 'id' => $decision]], 'rests_on' => [], 'used_at' => now()]));
        $who = fn (User $reader, string $kind, int $which): array => array_column($this->callAs($reader, 'GET', "/api/v1/workforce/mine/who-works-on?kind={$kind}&which={$which}&entity={$company->id}")->assertOk()->json('data'), 'id');
        $viewer = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);

        $this->assertSame([['d'.$this->layla->id], ['d'.$this->layla->id]], [$who($this->owner, 'task', (int) $task->id), $who($this->owner, 'decision', $decision)]);
        $this->assertSame(['d'.$this->layla->id], $who($this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]), 'decision', $decision));
        // The same as for one that does not exist.
        $this->assertSame([[], [], [], []], [$who($viewer, 'task', (int) $task->id), $who($viewer, 'task', (int) $task->id + 1000), $who($viewer, 'decision', $decision), $who($viewer, 'decision', $decision + 1000)]);
    }

    #[Test]
    public function a_task_and_a_record_of_an_older_center_lead_to_the_work_and_its_result_and_the_result_leads_back(): void
    {
        $company = $this->ours;
        $task = $this->legalTask();
        $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $order = $this->pastTheDoors(static fn () => WorkforceOrder::query()->where('task_id', $task->id)->sole());
        $plan = app(LegalEntityContext::class)->runOnly((int) $company->id, fn (): int => (int) StrategyPlan::query()->create(['legal_entity_id' => $company->id, 'name' => 'An invented plan', 'started_by' => $this->owner->id])->id);
        $other = $this->order($this->oursOffice, $this->layla, ['stage' => 'completed']);
        $this->pastTheDoors(fn () => WorkforceSkillUse::query()->create(['office_id' => $this->oursOffice->id, 'skill_key' => 'draft_plan', 'version' => 1, 'on_behalf_of' => $this->owner->id, 'deployment_id' => $this->layla->id, 'order_id' => $other->id, 'state' => 'done', 'took_ms' => 1,
            'asked' => 'a plan', 'sources' => [], 'made' => [['kind' => 'strategy_plan', 'id' => $plan]], 'rests_on' => [], 'used_at' => now()]));
        $ask = fn (User $reader, string $path): array => $this->callAs($reader, 'GET', '/api/v1/workforce/mine/'.$path)->assertOk()->json('data');

        $behind = $ask($this->insider, 'work-behind?tasks[]='.$task->id.'&tasks[]=99999');
        $this->assertSame([[(int) $task->id, 'd'.$this->layla->id, '/workforce/work/'.$order->id, null]], array_map(static fn (array $of): array => [$of['task'], $of['who']['id'], explode('?', $of['work']['to'])[0], $of['work']['result']], $behind));
        $this->assertSame([], $ask($this->stranger, 'work-behind?tasks[]='.$task->id));

        $told = $ask($this->insider, "who-works-on?kind=plan&which={$plan}");
        $this->assertSame([['d'.$this->layla->id, $other->id]], array_map(static fn (array $of): array => [$of['id'], $of['work']['id']], $told));
        $this->assertSame([], $ask($this->stranger, "who-works-on?kind=plan&which={$plan}"));

        // And back: what a result opened is named with its way for whoever may open it, and is only said to be there for others.
        $made = [['kind' => 'strategy_plan', 'id' => $plan], ['kind' => 'strategy_plan', 'id' => $plan], ['kind' => 'report_export', 'id' => 1]];
        $this->assertSame([['kind' => 'strategy_plan', 'title' => 'An invented plan', 'title_ar' => 'An invented plan', 'to' => '/strategy/plans/'.$plan]], MadeRecords::of($made, $this->insider));
        $this->assertSame([['kind' => 'strategy_plan', 'title' => null, 'title_ar' => null, 'to' => null]], MadeRecords::of($made, $this->stranger));
    }

    #[Test]
    public function work_behind_a_task_is_told_only_to_whoever_may_open_what_the_task_is_about(): void
    {
        $task = $this->legalTask();
        $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $about = fn (array $needs): int => app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn (): int => (int) StrategyDecision::query()->create(['legal_entity_id' => $this->ours->id, 'kind' => 'other', 'question' => 'Invented', 'language' => 'en', 'state' => 'draft', 'asked_by' => $this->owner->id, 'needs' => $needs])->id);
        $behind = fn (User $reader): array => array_column($this->callAs($reader, 'GET', '/api/v1/workforce/mine/work-behind?tasks[]='.$task->id)->assertOk()->json('data'), 'task');
        $isAbout = fn (int $decision) => $this->pastTheDoors(static fn () => Task::query()->withoutGlobalScopes()->whereKey($task->id)->update(['subject_type' => (new StrategyDecision)->getMorphClass(), 'subject_id' => $decision]));
        $reader = $this->userWith([P::STRATEGY_VIEW, P::LEGAL_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);

        $isAbout($about([]));
        $this->assertSame([[(int) $task->id], [(int) $task->id]], [$behind($reader), $behind($this->owner)]);
        $isAbout($about([P::SALES_VIEW]));
        $this->assertSame([[], [(int) $task->id]], [$behind($reader), $behind($this->owner)]);
    }

    private function officer(string $officer, ?WorkforceOffice $office = null): WorkforceDeployment
    {
        return $this->pastTheDoors(fn (): WorkforceDeployment => tap($this->employ($office ?? $this->oursOffice, as: ['name_en' => 'Officer', 'name_ar' => 'مسؤولة']), static fn (WorkforceDeployment $one) => $one->employee->update(['officer' => $officer])));
    }

    private function department(): WorkforceDepartment
    {
        return $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية', 'position' => 1])->refresh());
    }

    private function fresh(): WorkforceDeployment
    {
        return $this->pastTheDoors(fn (): WorkforceDeployment => WorkforceDeployment::query()->findOrFail($this->layla->id));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
