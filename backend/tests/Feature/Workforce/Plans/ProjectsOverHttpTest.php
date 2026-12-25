<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** What the pages of projects ask for and are told, by whom, and what a stranger gets. */
final class ProjectsOverHttpTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    private const FINANCE = 'Monthly review of finance for last month';

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheProjects();
        $this->viewer = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);
    }

    public function test_a_request_is_shown_as_a_plan_before_anything_is_kept(): void
    {
        $this->hire(['chief_of_staff', 'financial_analyst', 'cfo']);
        $answer = $this->asks($this->insider, 'POST', 'ask', ['request' => 'مراجعة مالية شهرية'])->assertOk()
            ->assertJsonPath('data.can_begin', true)->assertJsonPath('data.understood.playbook', 'month_of_finance')->assertJsonPath('data.understood.language', 'ar')->assertJsonPath('data.cost.state', 'nothing')
            ->assertJsonPath('data.chief.id', 'd'.$this->team['chief_of_staff']->id)->assertJsonPath('data.steps.0.who.id', 'd'.$this->team['financial_analyst']->id)->json('data');

        self::assertSame(['expenses', 'cash', 'owed', 'checks'], array_column($answer['missing'], 'step'));
        self::assertSame('d'.$this->team['cfo']->id, $answer['missing'][1]['instead'][0]['id']);
        self::assertNotSame('', $answer['missing'][1]['why']['text_ar']);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceProject::query()->count()));

        // What is missing is one question, with something to choose from.
        $this->asks($this->insider, 'POST', 'ask', ['request' => 'Do something about it'])->assertOk()->assertJsonPath('data.question.key', 'playbook')->assertJsonCount(17, 'data.question.choices')->assertJsonPath('data.can_begin', false);
        $this->asks($this->insider, 'POST', 'ask', ['request' => 'Look at entering a market'])->assertOk()->assertJsonPath('data.question.key', 'countries')->assertJsonPath('data.question.type', 'several');
        // What was asked for and does not happen is told by name.
        $this->asks($this->insider, 'POST', 'ask', ['request' => 'Monthly review of finance, and order the first stock'])->assertOk()->assertJsonPath('data.understood.outside.0.key', 'buy');
        $this->asks($this->insider, 'POST', 'ask', ['request' => 'When should we reorder the stock?'])->assertOk()->assertJsonPath('data.understood.outside', []);
        $this->asks($this->insider, 'POST', 'ask', ['request' => 'x'])->assertUnprocessable();
        $this->asks($this->insider, 'POST', 'ask', ['request' => self::FINANCE, 'known' => ['rights' => 'all']])->assertUnprocessable();
        $this->asks($this->viewer, 'POST', 'ask', ['request' => self::FINANCE])->assertForbidden();
    }

    public function test_a_project_goes_from_the_request_to_the_decision(): void
    {
        $this->hire($this->rolesOf('pressure_on_cash'));
        $made = $this->asks($this->insider, 'POST', 'projects', ['request' => 'We are short of cash', 'look_on' => now()->addDays(30)->toDateString()])->assertCreated()
            ->assertJsonPath('data.state', 'proposed')->assertJsonPath('data.proposed.number', 1)->assertJsonPath('data.plan', null)->assertJsonPath('meta.stood_there', false)->json('data');
        self::assertSame(['change', 'accept', 'refuse', 'cancel'], $made['may']);
        $this->asks($this->insider, 'POST', 'projects', ['request' => 'We are short of cash'])->assertOk()->assertJsonPath('data.id', $made['id'])->assertJsonPath('meta.stood_there', true);

        $at = 'projects/'.$made['id'];
        $this->asks($this->insider, 'POST', $at.'/accept', ['number' => 1, 'seen' => 99])->assertConflict();
        $begun = $this->asks($this->insider, 'POST', $at.'/accept', ['number' => 1, 'seen' => $made['seen']])->assertOk()->assertJsonPath('data.state', 'running')->assertJsonPath('data.proposed', null)
            ->assertJsonPath('data.plan.accepted_as', 'person')->assertJsonPath('data.steps', ['all' => 5, 'done' => 0, 'without' => 0])->json('data');
        self::assertNotNull($begun['plan']['steps'][0]['became']['order_id']);
        $this->asks($this->insider, 'POST', $at.'/decide', ['yes' => true, 'seen' => $begun['seen']])->assertUnprocessable()->assertJsonPath('problems.0', 'nothing_to_decide');

        $done = $this->workersCome($this->pastTheDoors(static fn (): WorkforceProject => WorkforceProject::query()->findOrFail($made['id'])));
        $shown = $this->asks($this->insider, 'GET', $at)->assertOk()->assertJsonPath('data.state', 'to_decide')->assertJsonPath('data.result.id', $done->result_id)->assertJsonPath('data.steps.done', 5)->json('data');
        self::assertContains('decide', $shown['may']);
        $this->asks($this->insider, 'POST', $at.'/decide', ['yes' => false, 'seen' => $shown['seen']])->assertUnprocessable();
        $this->asks($this->insider, 'POST', $at.'/decide', ['yes' => true, 'note' => 'Go', 'next' => [['title' => 'Speak to them', 'to' => 'u'.$this->insider->id]], 'seen' => $shown['seen']])->assertOk()
            ->assertJsonPath('data.state', 'completed')->assertJsonPath('data.verdict.key', 'accepted')->assertJsonPath('data.led_to.0.kind', 'order');
        $seen = $this->asks($this->insider, 'GET', $at)->json('data.seen');
        $this->asks($this->insider, 'POST', $at.'/outcome', ['outcome' => 'came_true', 'seen' => $seen])->assertOk()->assertJsonPath('data.outcome.key', 'came_true');
    }

    public function test_whoever_only_gives_work_asks_for_the_yes_and_whoever_only_looks_changes_nothing(): void
    {
        $this->hire($this->rolesOf('month_of_finance'));
        $giver = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN, P::WORKFORCE_USE_AI, P::DASHBOARD_VIEW, P::LEGAL_VIEW, P::REPORTS_VIEW], [$this->books['ours']->id]);
        $made = $this->asks($giver, 'POST', 'projects', ['request' => self::FINANCE])->assertCreated()->json('data');
        self::assertSame(['change', 'ask_for_yes', 'cancel'], $made['may']);

        $at = 'projects/'.$made['id'];
        $this->asks($giver, 'POST', $at.'/accept', ['number' => 1, 'seen' => $made['seen']])->assertForbidden();
        $this->asks($giver, 'POST', $at.'/ask_for_yes', ['number' => 1, 'seen' => $made['seen']])->assertOk();
        $line = $this->asks($this->owner, 'GET', 'approvals')->assertOk()->json('data.0');
        self::assertSame('workforce.plan.start', $line['operation']['key'] ?? $line['operation']);
        self::assertSame([], $this->answerAtTheGate((int) $line['id'], $this->owner));
        $this->asks($giver, 'GET', $at)->assertOk()->assertJsonPath('data.state', 'running')->assertJsonPath('data.plan.accepted_as', 'approval');

        $this->asks($this->viewer, 'GET', $at)->assertOk()->assertJsonPath('data.may', []);
        $this->asks($this->viewer, 'POST', $at.'/cancel', ['why' => 'No', 'seen' => 1])->assertForbidden();
        // Somebody else who gives work here did not ask for it and does not answer for it.
        $other = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], [$this->books['ours']->id]);
        $this->asks($other, 'POST', $at.'/cancel', ['why' => 'No', 'seen' => 1])->assertForbidden()->assertJsonPath('problems.0', 'not_yours_to_do');
    }

    public function test_the_list_says_what_comes_first_and_why(): void
    {
        $this->hire([...$this->rolesOf('month_of_finance'), ...array_diff($this->rolesOf('pressure_on_cash'), $this->rolesOf('month_of_finance'))]);
        $usual = $this->askFor(self::FINANCE);
        $urgent = $this->askFor('We are short of cash, this is urgent', about: ['due_on' => now()->addDays(1)->toDateString()]);
        $over = $this->askFor('How is the data quality?');
        self::assertSame([], $this->does('cancel', $over, why: 'Not now'));

        $list = $this->asks($this->viewer, 'GET', 'projects')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.may', []);
        self::assertSame([$urgent->id, $usual->id, $over->id], $list->json('data.*.id'));
        self::assertSame(['due', 'pressed', 'waits_for_a_person'], array_column($list->json('data.0.comes_first.because'), 'key'));
        self::assertNull($list->json('data.2.comes_first'));
        self::assertSame([$over->id], $this->asks($this->viewer, 'GET', 'projects?state=over')->json('data.*.id'));
        self::assertSame([$usual->id], $this->asks($this->viewer, 'GET', 'projects?state=open&page=2&per_page=1')->json('data.*.id'));
        self::assertSame([$usual->id], $this->asks($this->viewer, 'GET', 'projects?search=FINANCE')->json('data.*.id'));
        self::assertSame([], $this->asks($this->viewer, 'GET', 'projects?who=me')->json('data'));
        $this->asks($this->viewer, 'GET', 'projects?state=sleeping')->assertUnprocessable();
    }

    public function test_each_part_tells_when_it_was_done_and_what_came_of_it_and_the_project_what_happened(): void
    {
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        $at = 'projects/'.$project->id;
        self::assertSame([], $this->asks($this->insider, 'GET', $at)->assertOk()->json('data.trail'));
        self::assertSame([], $this->does('accept', $project, number: 1));

        $begun = $this->asks($this->insider, 'GET', $at)->assertOk()->assertJsonPath('data.trail.0.type', 'project.stage')->json('data.plan.steps.0.became');
        self::assertSame([0, null, null, null], [$begun['attempts'], $begun['began_at'], $begun['ended_at'], $begun['result']]);

        $this->workersCome($this->fresh($project));
        $whole = $this->asks($this->insider, 'GET', $at)->assertOk()->assertJsonPath('data.state', 'completed')->json('data');
        $part = $whole['plan']['steps'][0]['became'];
        $this->travelTo(now()->addMinute());
        self::assertSame(1, $part['attempts']);
        self::assertTrue(CarbonImmutable::parse($part['began_at'])->lessThanOrEqualTo(CarbonImmutable::parse($part['ended_at'])) && CarbonImmutable::parse($part['ended_at'])->isPast());
        $this->asks($this->insider, 'GET', 'results/'.$part['result']['id'])->assertOk()->assertJsonPath('data.order_id', $part['order_id']);

        self::assertSame('project.stage', $whole['trail'][0]['type']);
        self::assertSame('completed', $whole['trail'][0]['facts']['to']);
        $first = array_find($whole['trail'], static fn (array $one): bool => ($one['about']['to'] ?? null) === '/workforce/work/'.$part['order_id'] && $one['type'] === 'order.stage');
        self::assertSame([$whole['plan']['steps'][0]['title_ar'], 'completed'], [$first['about']['title_ar'], $first['facts']['to']]);
        self::assertSame($seqs = array_column($whole['trail'], 'seq'), collect($seqs)->sortDesc()->values()->all());
    }

    public function test_why_something_comes_first_is_said_as_people_count(): void
    {
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        $today = $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office): CarbonImmutable => app(OfficeClock::class)->today($office));
        $said = ['0' => ['It is due today', 'موعده اليوم'], '1' => ['It is due tomorrow', 'موعده غداً'], '2' => ['It is due in 2 days', 'موعده بعد يومين'], '7' => ['It is due in 7 days', 'موعده بعد 7 أيام'], '12' => ['It is due in 12 days', 'موعده بعد 12 يوماً'], '-3' => ['It was due 3 days ago', 'فات موعده منذ 3 أيام']];

        foreach ($said as $days => $words) {
            $this->pastTheDoors(static fn () => $project->forceFill(['due_on' => $today->addDays((int) $days)->toDateString()])->save());
            $first = $this->asks($this->insider, 'GET', 'projects')->assertOk()->json('data.0.comes_first.because.0');
            self::assertSame($words, [$first['text'], $first['text_ar']]);
        }
    }

    public function test_versions_of_the_plan_stay_readable(): void
    {
        $this->hire($this->rolesOf('month_of_finance'));
        $made = $this->asks($this->insider, 'POST', 'projects', ['request' => self::FINANCE])->json('data');
        $at = 'projects/'.$made['id'];
        $this->asks($this->insider, 'POST', $at.'/change', [])->assertNotFound();
        $this->asks($this->insider, 'POST', $at.'/plans', ['known' => ['without' => ['owed']], 'because' => 'Known already', 'seen' => $made['seen']])->assertOk()->assertJsonPath('data.proposed.number', 2)->assertJsonCount(2, 'data.plans');
        $this->asks($this->viewer, 'GET', $at.'/plans/1')->assertOk()->assertJsonPath('data.state', 'replaced')->assertJsonCount(5, 'data.steps');
        $this->asks($this->viewer, 'GET', $at.'/plans/2')->assertOk()->assertJsonPath('data.because', 'Known already')->assertJsonPath('data.understood.known.without', ['owed'])->assertJsonCount(4, 'data.steps');
        $this->asks($this->viewer, 'GET', $at.'/plans/3')->assertNotFound();
        $this->asks($this->viewer, 'GET', 'playbooks')->assertOk()->assertJsonCount(17, 'data')->assertJsonPath('meta.may', []);
        $this->asks($this->insider, 'GET', 'playbooks')->assertOk()->assertJsonPath('meta.may', ['ask']);
    }

    public function test_a_project_of_another_office_is_not_there(): void
    {
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        $at = 'projects/'.$project->id;
        $acts = ['plans', 'accept', 'refuse', 'ask_for_yes', 'without', 'decide', 'outcome', 'cancel'];

        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/{$at}")->assertNotFound();
        $this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/{$at}")->assertNotFound();
        $all = ['seen' => 1, 'number' => 1, 'why' => 'Invented', 'step' => 'cash', 'yes' => true, 'outcome' => 'partly', 'known' => ['without' => ['cash']]];

        foreach ($acts as $act) {
            $this->callAs($this->stranger, 'POST', "/api/v1/workforce/offices/{$this->theirsOffice->id}/{$at}/{$act}", $all)->assertNotFound();
        }

        self::assertSame([], $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/projects")->assertOk()->json('data'));
        // Off, the center answers nobody.
        $this->turnTheWorkforce(false);
        self::assertContains($this->asks($this->insider, 'GET', $at)->status(), [403, 404]);
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
