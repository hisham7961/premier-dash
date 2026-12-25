<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Workforce\Orders\Stage;
use App\Models\Approval;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** What a version of a plan is held to: its words, its days, its risk, and that it begins whole or not at all. */
final class AnotherVersionTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    private const FINANCE = 'Monthly review of finance for last month';

    public function test_a_plan_that_cannot_begin_by_policy_leaves_nothing_on_the_board(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'), but: ['may_begin' => ['plan_work']]);
        // The whole and two of its five parts would fit.
        config(['premier.workforce.orders.open' => 3]);
        $project = $this->askFor(self::FINANCE, begins: true);

        self::assertSame([WorkforceProject::PROPOSED, null, []], [$project->state, $project->whole_id, $this->orders($project)]);
        config(['premier.workforce.orders.open' => 100]);
        self::assertSame([], $this->does('accept', $project, number: 1));
        self::assertCount(6, $this->orders($project));
    }

    public function test_the_whole_of_another_version_is_what_it_would_be_if_it_were_asked_for_now(): void
    {
        $this->openTheProjects();
        $this->hire(array_values(array_unique([...$this->rolesOf('month_of_finance'), ...$this->rolesOf('compliance_health')])));
        $project = $this->askFor(self::FINANCE, about: ['responsible' => $this->owner->id]);
        self::assertSame([], $this->does('accept', $project, number: 1));
        self::assertSame(['routine', null], [$this->fresh($project)->whole->risk, $this->fresh($project)->whole->reviewer_user_id]);

        self::assertSame([], $this->does('change', $project, known: ['reviewer' => 'u'.$this->owner->id], because: null, request: 'How is our compliance?'));
        self::assertSame([], $this->does('accept', $project, number: 2));
        $changed = $this->fresh($project)->whole;

        $asked = $this->askFor('How is our compliance? ', ['reviewer' => 'u'.$this->owner->id, 'without' => ['papers']], ['responsible' => $this->owner->id]);
        self::assertSame($project->id, $asked->id);
        self::assertSame([], $this->does('cancel', $project, why: 'Asked for afresh'));
        $asked = $this->askFor('How is our compliance?', ['reviewer' => 'u'.$this->owner->id], ['responsible' => $this->owner->id]);
        self::assertSame([], $this->does('accept', $asked, number: 1));
        $afresh = $this->fresh($asked)->whole;

        $of = static fn (WorkforceOrder $one): array => $one->only(['purpose', 'input', 'expects', 'risk', 'reviewer_user_id', 'playbook_key']);
        self::assertSame(['moderate', $this->owner->id, 'compliance_health'], [$changed->risk, $changed->reviewer_user_id, $changed->playbook_key]);
        self::assertEquals($of($afresh), $of($changed));
        self::assertSame(...array_map(fn (WorkforceOrder $one): string => $this->pastTheDoors(static fn (): string => $one->task()->withoutGlobalScopes()->firstOrFail()->title), [$afresh, $changed]));
    }

    public function test_the_joined_result_of_another_version_is_headed_by_what_it_is_about(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('investment'));
        $project = $this->workersCome($this->begun('Should we invest in a second warehouse?'));
        self::assertSame([], $this->does('change', $project, known: ['period' => ['from' => '2026-01-01', 'to' => '2026-03-31']], because: null, request: 'Should we invest in a factory?'));
        self::assertSame([], $this->does('accept', $project, number: 2));
        $project = $this->workersCome($project);
        $head = $this->results($project->whole)->last()->content['asked'];

        self::assertStringContainsString('a factory', $head['title']);
        self::assertStringNotContainsString('warehouse', $head['title'].$head['purpose']);
        self::assertSame(['2026-01-01', '2026-03-31'], [$head['period']['from'], $head['period']['to']]);
    }

    public function test_a_plan_can_take_as_many_versions_as_are_promised_and_what_ended_takes_no_room(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);

        foreach (['last_quarter', 'last_year', 'this_year', 'this_quarter'] as $at => $range) {
            // Some parts are done, some run and some wait when the next version comes.
            $project = $this->workersCome($project, 2);
            self::assertSame([], $this->does('change', $project, known: ['period' => ['range' => $range]], because: null), $range);
            self::assertSame([], $this->does('accept', $project, number: $at + 2), $range);
        }

        self::assertCount(5, array_filter($this->orders($project), static fn (WorkforceOrder $one): bool => $one->parent_id !== null && ! $one->stage->isSettled()));
        self::assertSame(WorkforceProject::COMPLETED, $this->workersCome($project)->state);
    }

    public function test_a_plan_with_more_steps_than_its_chief_may_have_parts_says_so_before_anybody_says_yes(): void
    {
        $this->openTheProjects();
        $this->hire(['chief_of_staff'], but: ['limits' => ['children' => 4]]);
        $this->hire(array_diff($this->rolesOf('month_of_finance'), ['chief_of_staff']));

        self::assertSame([['plan_has_too_many_steps'], false], [$this->planned(self::FINANCE)->problems, $this->planned(self::FINANCE)->canBegin()]);
        self::assertSame([[], true, 4], [($four = $this->planned(self::FINANCE, ['without' => ['owed']]))->problems, $four->canBegin(), $four->limits['steps']]);
    }

    public function test_a_plan_holds_to_the_days_it_was_made_for(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        $results = $this->part($project, 'results');
        self::assertEquals(['from' => '2026-11-01', 'to' => '2026-11-30'], $this->plan($project)->draft()->understood['days']);
        $this->workersCome($project, 3);
        self::assertSame(Stage::Completed, $this->pastTheDoors(static fn (): Stage => $results->refresh()->stage));

        // The same month: what is done still fits.
        $this->travelTo('2026-12-20 09:00:00');
        self::assertSame([], $this->does('change', $project, known: ['without' => ['expenses']], because: null));
        self::assertSame([], $this->does('accept', $project, number: 2));
        self::assertSame([$results->id, 1], [$this->steps($project)['results']->order_id, $this->steps($project)['results']->kept_from]);

        // `Last month` is another month now, for every part and for the whole.
        $this->travelTo('2027-02-08 09:00:00');
        self::assertSame([], $this->does('change', $project, known: ['without' => ['expenses', 'owed']], because: null));
        self::assertSame([], $this->does('accept', $project, number: 3));
        $steps = $this->steps($project);
        self::assertSame([null, true], [$steps['results']->kept_from, $steps['results']->order_id !== $results->id]);

        foreach ([$steps['results']->order, $steps['cash']->order, $this->fresh($project)->whole] as $one) {
            self::assertSame(['2027-01-01', '2027-01-31'], [$one->input['period']['from'], $one->input['period']['to']]);
        }
    }

    public function test_what_runs_keeps_its_name_and_its_words_until_another_version_is_accepted(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        [$title, $risk] = [$project->title, $project->risk];
        self::assertSame([], $this->does('change', $project, known: [], because: null, request: 'We are short of cash'));
        self::assertSame([$title, self::FINANCE, 'month_of_finance'], array_values($this->fresh($project)->only(['title', 'request', 'playbook_key'])));

        self::assertSame([], $this->does('refuse', $project, number: 2, why: 'Stay with the review'));
        self::assertSame([$title, self::FINANCE, $risk, WorkforceProject::RUNNING], array_values($this->fresh($project)->only(['title', 'request', 'risk', 'state'])));
        // The next change begins from what runs, and not from what was refused.
        self::assertSame([], $this->does('change', $project, known: ['without' => ['owed']], because: null));
        self::assertSame(['month_of_finance', self::FINANCE], [$this->plan($project)->draft()->understood['playbook'], $this->plan($project)->draft()->understood['request']]);

        self::assertSame([], $this->does('change', $project, known: [], because: null, request: 'We are short of cash'));
        self::assertSame([], $this->does('accept', $project, number: 4));
        self::assertSame(['We are short of cash', 'pressure_on_cash'], array_values($this->fresh($project)->only(['request', 'playbook_key'])));
        self::assertNotSame($title, $this->fresh($project)->title);
    }

    public function test_a_yes_at_the_gate_that_cannot_begin_says_why_and_can_be_said_again(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        [$asked] = $this->does('askForAYes', $project, number: 1, note: null);
        $chief = fn (string $state) => $this->pastTheDoors(fn () => WorkforceDeployment::query()->whereKey($this->team['chief_of_staff']->id)->update(['state' => $state]));
        $yes = fn () => $this->actingAs($this->owner)->postJson('/api/v1/workforce/offices/'.$this->oursOffice->id.'/approvals/'.$asked->id.'/approve', ['digest' => $asked->payload_digest, 'note' => 'Yes']);

        $chief('suspended');
        self::assertStringContainsString((string) __('workforce_chief.problems.nobody_joins_the_parts', [], 'en'), $yes()->assertStatus(422)->content());
        config(['premier.workforce.orders.open' => 3]);
        $chief('active');
        self::assertStringContainsString((string) __('workforce_chief.problems.too_much_is_open', [], 'en'), $yes()->assertStatus(422)->content());
        self::assertSame([[], Approval::PENDING, WorkforceProject::PROPOSED], [$this->orders($project), Approval::query()->withoutGlobalScopes()->findOrFail($asked->id)->status, $this->fresh($project)->state]);

        config(['premier.workforce.orders.open' => 100]);
        $yes()->assertOk();
        self::assertSame(WorkforceProject::RUNNING, $this->fresh($project)->state);
    }

    public function test_the_same_words_about_other_days_are_another_project_and_about_the_same_days_the_same(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $words = 'Monthly review of finance';
        $month = $this->askFor($words);
        self::assertSame($month->id, $this->askFor($words, ['period' => ['range' => 'last_month']])->id);
        self::assertNotSame($month->id, $this->askFor($words, ['period' => ['range' => 'last_year']])->id);
    }

    public function test_what_a_step_asked_for_is_answered_one_thing_after_the_other(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        self::assertSame([], $this->does('change', $project, known: ['fields' => ['results' => ['one' => ['a', 'b'], 'two' => 1]]], because: null));
        self::assertSame([], $this->does('change', $project, known: ['fields' => ['results' => ['one' => ['c']], 'cash' => ['three' => 3]]], because: null));
        self::assertEquals(['results' => ['one' => ['c'], 'two' => 1], 'cash' => ['three' => 3]], $this->plan($project)->draft()->understood['known']['fields']);
    }

    /** @return list<WorkforceOrder> */
    private function orders(WorkforceProject $project): array
    {
        return $this->pastTheDoors(static fn (): array => WorkforceOrder::query()->where('project_id', $project->id)->orderBy('id')->get()->all());
    }
}
