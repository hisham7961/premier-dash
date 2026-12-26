<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Academy\Curricula;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Rhythm\ProposesASchedule;
use App\Domain\Workforce\Skills\SkillCall;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/**
 * An office in which one of everything waits for the word of somebody, for its hour or for something else, each made
 * as the pages make it. What is made here is about one employee, is asked for by one person and is answered by others.
 */
trait WhatWaitsInAnOffice
{
    use TheOneWay;

    /** @var array<string, int> the employees, by what they are here for */
    private array $staff = [];

    /** Work that is done: what may be opened again. */
    private int $done = 0;

    /** @var array<string, array{0: string, 1: int}> what waits: its table and its number */
    private array $waits = [];

    private function oneOfEverythingWaits(): void
    {
        $this->openTheWay();
        $this->aModelSays([]);

        foreach (['works' => 'financial_analyst', 'also' => 'financial_analyst', 'guarded' => 'expense_controller', 'plans' => 'chief_of_staff', 'looks out' => 'market_researcher'] as $here => $role) {
            $this->staff[$here] = $this->isAtWorkAlready($role)['id'];
            // Whoever is put to rest comes back only after a test.
            $this->isTriedAlready($this->staff[$here]);
        }

        $this->does('writes', 'POST', 'departments', ['keys' => ['operations', 'commerce']]);

        foreach (['gives', 'looks', 'decides'] as $does) {
            $this->does('writes', 'POST', 'people', ['user_id' => $this->who($does)->id, 'title_en' => 'Colleague', 'title_ar' => 'زميل']);
        }

        $this->workOfEachKind();
        $this->whatIsLookedAt();
        $this->projects();
        $this->termsThatWait();
        $this->rightsMoneyAndHours();
        $this->whatIsTaught();
        $this->talk();
    }

    private function isWaiting(string $name, string $table, int $id): int
    {
        $this->waits[$name] = [$table, $id];

        return $id;
    }

    private function termsOf(int $employee): int
    {
        return (int) DB::table('workforce_deployments')->where('id', $employee)->value('version_id');
    }

    /** As a trial leaves them, without its exercises: tried for all that they were taken on for, and limited to it. */
    private function isTriedAlready(int $employee, ?int $version = null): void
    {
        $terms = DB::table('workforce_deployment_versions')->find($version ?? $this->termsOf($employee));
        $skills = array_column(json_decode((string) $terms->terms, true)['skills'], 'key');
        $curriculum = $this->pastTheDoors(static fn () => app(Curricula::class)->of(WorkforceDeploymentVersion::query()->findOrFail($terms->id)));
        DB::table('workforce_trials')->insert([
            'office_id' => $this->here()->id, 'deployment_id' => $employee, 'version_id' => $terms->id, 'digest' => $terms->digest, 'curriculum' => $curriculum->key, 'curriculum_version' => $curriculum->version(), 'is_whole' => true, 'asked' => '[]',
            'state' => 'ended', 'passed' => false, 'covers' => json_encode($skills), 'right_count' => 9, 'wrong_count' => 1, 'not_run_count' => 0, 'asked_by' => $this->who('writes')->id,
            'asked_at' => now(), 'began_at' => now(), 'ended_at' => now(), 'holds_until' => now()->addYear()->toDateString(),
        ]);
    }

    private function department(string $key): int
    {
        return (int) DB::table('workforce_departments')->where('office_id', $this->here()->id)->where('key', $key)->value('id');
    }

    /** @param  array<string, mixed>  $with */
    private function gives(string $title, array $with = [], string $to = 'works'): int
    {
        return $this->does('gives', 'POST', 'orders', $with + [
            'title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->staff[$to], 'expects' => ['result' => 'The month'],
            'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true,
        ])['id'];
    }

    /** @param  array<string, mixed>  $with */
    private function act(int $order, string $act, array $with = [], string|User $by = 'gives'): mixed
    {
        return $this->does($by, 'POST', "orders/{$order}/{$act}", $with + ['seen' => $this->does($by, 'GET', 'orders/'.$order)['seen']]);
    }

    private function workOfEachKind(): void
    {
        $apart = $this->department('operations');
        $this->pastTheDoors(fn () => DB::table('workforce_deployments')->where('id', $this->staff['guarded'])->update(['department_id' => $apart]));
        $this->does('governs', 'POST', 'governance/policies', ['act' => 'read_figures', 'rule' => 'approve', 'department' => $apart, 'because' => 'Read first']);
        $byHand = ['to' => 'u'.$this->who('decides')->id];

        foreach ([
            'work for a yes' => [[], 'guarded'],
            'work for an answer' => [['input' => [], 'purpose' => 'Look into it']],
            'work not begun' => [['begins' => false]],
            'work paused' => [[]],
            'work of a person' => [$byHand],
            'work declined' => [$byHand],
            'work asked back' => [$byHand],
            'work for money' => [['input' => ['question' => 'What do others ask for the same?'], 'skill' => 'public_research'], 'looks out'],
            'work to look at' => [[]],
        ] as $name => $how) {
            $this->isWaiting($name, 'workforce_orders', $this->gives(ucfirst($name), ...$how));
        }

        $this->isWaiting('work after another', 'workforce_orders', $this->gives('After another', ['after' => [$this->waits['work for an answer'][1]]]));
        $this->act($this->waits['work paused'][1], 'pause', ['why' => 'Later']);
        $this->act($this->waits['work declined'][1], 'decline', ['why' => 'Not mine'], 'decides');
        $this->act($this->waits['work asked back'][1], 'ask-back', ['question' => 'Which month?'], 'decides');
        $this->done = $this->gives('Done');
        $this->theClockComesBy();
    }

    private function whatIsLookedAt(): void
    {
        $this->looksAt($this->done);
        $made = (int) DB::table('workforce_deliverables')->where('order_id', $this->done)->value('id');
        $this->isWaiting('look by sample', 'workforce_reviews', $this->does($this->owner, 'POST', "quality/results/{$made}/look")['id']);
        $this->isWaiting('look by a person', 'workforce_reviews', (int) DB::table('workforce_reviews')->where('order_id', $this->waits['work to look at'][1])->value('id'));
    }

    private function projects(): void
    {
        $without = ['known' => ['without' => ['cash', 'owed']]];
        $made = $this->does('gives', 'POST', 'projects', ['request' => 'Monthly review of finance'] + $without);
        $this->does('gives', 'POST', 'projects/'.$this->isWaiting('plan for a yes', 'workforce_projects', $made['id']).'/ask_for_yes', ['number' => 1, 'seen' => $made['seen']]);
        $made = $this->does('decides', 'POST', 'projects', ['request' => 'Monthly review of finance for April 2026'] + $without);
        $this->does('decides', 'POST', 'projects/'.$this->isWaiting('project under way', 'workforce_projects', $made['id']).'/accept', ['number' => 1, 'seen' => $made['seen']]);
        $this->isWaiting('project that asks', 'workforce_projects', $this->does('gives', 'POST', 'projects', ['request' => 'Prepare a contract with a supplier'])['id']);
        $this->theClockComesBy();
    }

    private function termsThatWait(): void
    {
        $moves = fn (int $employee, string $to, string $by = 'writes'): mixed => $this->does($by, 'POST', "deployments/{$employee}/moves", ['to' => $to, 'reason' => 'So', 'lock_version' => $this->does($by, 'GET', 'deployments/'.$employee)['lock_version']]);

        foreach (['new terms read' => 'works', 'new terms tried' => 'also'] as $name => $whose) {
            $one = $this->does('writes', 'GET', $at = 'deployments/'.$this->staff[$whose]);
            $terms = json_decode((string) DB::table('workforce_deployment_versions')->where('id', $one['in_force']['id'])->value('terms'), true);
            $version = $this->does('writes', 'POST', $at.'/versions', ['lock_version' => $one['lock_version'], 'terms' => ['instructions' => 'Say it shorter'] + $terms])['id'];
            $goes = fn (string $to): mixed => $this->does('writes', 'POST', "versions/{$version}/moves", ['to' => $to, 'lock_version' => $this->does('writes', 'GET', $at)['lock_version']]);
            $this->isWaiting($name, 'workforce_deployment_versions', $version);
            $goes('testing');

            if ($whose === 'works') {
                $this->isTriedAlready($this->staff[$whose], $version);
                $goes('in_review');
            }
        }

        foreach (['testing' => ['Nadia', 'نادية'], 'in_review' => ['Yasmin', 'ياسمين']] as $until => [$en, $ar]) {
            $one = $this->does('writes', 'POST', 'employees', ['role' => 'financial_analyst', 'name_en' => $en, 'name_ar' => $ar, 'place' => [
                'responsible_user_id' => $this->who('gives')->id, 'reviewer_user_id' => $this->who('looks')->id, 'manager_user_id' => $this->who('decides')->id,
            ]]);
            $this->isWaiting('newcomer '.($until === 'testing' ? 'tried' : 'read'), 'workforce_deployments', $one['id']);
            $moves($one['id'], 'testing');

            if ($until === 'in_review') {
                $this->isTriedAlready($one['id'], $one['open_version']['id']);
                $moves($one['id'], 'in_review');
            }
        }

        $aside = $this->isWaiting('employee put aside', 'workforce_deployments', $this->isAtWorkAlready('sales_analyst')['id']);
        $this->isTriedAlready($aside);
        $moves($aside, 'suspended', 'appoints');
        // The last of all: whoever is tried for something else takes it along.
        $this->isWaiting('trial', 'workforce_trials', $this->does('writes', 'POST', "academy/employees/{$this->staff['also']}/trials", ['version_id' => $this->waits['new terms tried'][1]])['id']);
    }

    private function rightsMoneyAndHours(): void
    {
        $this->isWaiting('right asked for', 'workforce_grants', $this->does('governs', 'POST', 'governance/employees/'.$this->staff['works'].'/grants', ['permissions' => [P::SALES_VIEW_CUSTOMERS], 'purpose' => 'The month', 'because' => 'Once', 'days' => 20])['id']);
        $this->isWaiting('money asked for', 'workforce_budgets', $this->does('pays', 'POST', 'costs/budgets', ['scope' => 'office', 'currency' => 'USD', 'month_money' => '100.00', 'paid_sources' => ['scripted'], 'limits' => (object) [], 'when_near' => 'go_on', 'because' => 'Needed'])['id']);
        $this->isWaiting('hour set', 'workforce_schedules', $this->does('gives', 'POST', 'schedules', ['deployment' => $this->staff['works'], 'name' => 'The month each morning', 'every' => 'day', 'at' => '08:00', 'method' => 'finance_picture', 'purpose' => 'To know what is earned'])['id']);
        $this->isWaiting('hour proposed', 'workforce_schedules', $this->inOffice($this->here(), $this->who('gives'), function (WorkforceOffice $office, User $by): int {
            $acting = ActingFor::employee(WorkforceDeployment::query()->findOrFail($this->staff['works']), $by, $office, [P::DASHBOARD_VIEW]);
            $asked = ['what' => 'Look at what sells on Sundays', 'every' => 'week', 'from' => '2026-06-14'];

            return app(ProposesASchedule::class)->run(new SkillCall($acting, $asked, $this->createStub(Pulse::class), $this->createStub(Purse::class)))->made[0]['id'];
        }));
        $this->isWaiting('draft of the house', 'workforce_layouts', $this->does('writes', 'POST', 'layout/draft')['id'] ?? (int) DB::table('workforce_layouts')->where('state', 'draft')->value('id'));
    }

    private function whatIsTaught(): void
    {
        foreach (['paper to read' => 'Counting shelves', 'paper for a yes' => 'Counting boxes'] as $name => $title) {
            $one = $this->does('writes', 'POST', 'academy/materials', ['kind' => 'procedure', 'title' => $title, 'language' => 'en', 'text' => $title.' begins on the left.', 'deployment_id' => $this->staff['works']]);
            $this->isWaiting($name, 'workforce_materials', $one['id']);
            $name === 'paper for a yes' && $this->does('writes', 'POST', "academy/materials/{$one['id']}/act", ['act' => 'read', 'lock_version' => $one['lock_version']]);
        }

        $this->isWaiting('exercise', 'workforce_exercises', $this->does('writes', 'POST', 'academy/exercises', ['kind' => 'arithmetic', 'skill' => 'financial_analysis', 'title' => 'x', 'input' => ['from' => '@last.from', 'to' => '@last.to'], 'expects' => [['at' => 'figure.net_profit', 'is' => '155.000 KWD']], 'reckoning' => 'r'])['id']);
        $this->isWaiting('curriculum', 'workforce_curricula', $this->does('writes', 'POST', 'academy/curricula', ['title_en' => 'Shelves', 'title_ar' => 'الرفوف', 'role' => null, 'comes_first' => [], 'exercises' => [], 'materials' => [], 'knows' => [['en' => 'Shelves', 'ar' => 'الرفوف']]])['id']);

        $lesson = $this->does('gives', 'POST', 'academy/lessons', ['title' => 'Rent first', 'language' => 'en', 'recommended' => 'Look at the rent before the sales.', 'order_id' => $this->waits['work to look at'][1]]);
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'review', 'lock_version' => $lesson['lock_version'], 'cause' => 'likely', 'better' => 'Name the rent first.']);
        $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'propose', 'lock_version' => $lesson['lock_version']]);
        $this->isWaiting('lesson', 'workforce_lessons', $lesson['id']);

        $this->isWaiting('what was said of a result', 'workforce_feedback', $this->act($this->waits['work to look at'][1], 'feedback', ['verdict' => 'incomplete', 'reason' => 'The rent was not named', 'right_answer' => 'More'])['id']);
        $this->isWaiting('something to remember', 'workforce_knowledge', $this->does('writes', 'POST', 'knowledge', ['kind' => 'lesson', 'about' => 'Aim', 'text' => 'Ask for more', 'layer' => 'employee', 'deployment_id' => $this->staff['works'], 'confidence' => 'high'])['id']);
    }

    private function talk(): void
    {
        foreach (['meeting called' => ['starts_at' => '2026-06-09T09:00:00Z'], 'meeting open' => []] as $name => $when) {
            $id = $this->isWaiting($name, 'workforce_meetings', $this->does('gives', 'POST', 'meetings', $when + [
                'subject' => $name, 'aim' => 'To agree', 'kind' => 'work', 'people' => [$this->who('decides')->id], 'employees' => [['id' => $this->staff['works'], 'asked_for' => 'May']],
            ])['id']);
        }

        foreach (['gives', 'decides'] as $one) {
            $this->does($one, 'POST', "meetings/{$id}/join");
        }

        $this->isWaiting('point to decide', 'workforce_meeting_items', $this->does('gives', 'POST', "meetings/{$id}/items", ['kind' => 'decision', 'words' => 'Rent is looked at in June'])['minutes']['decisions'][0]['id']);
        $this->isWaiting('act to give', 'workforce_meeting_items', $this->does('gives', 'POST', "meetings/{$id}/items", ['kind' => 'action', 'words' => 'Bring May once more', 'to' => 'd'.$this->staff['works'], 'due_on' => '2026-06-10'])['minutes']['actions'][0]['id']);
    }
}
