<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceRunStep;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Throwable;

/**
 * One way through everything, as the pages go it: only by addresses, with everything bound as it is in production.
 *
 * Two companies go it side by side, `ours` and `theirs`: the same name, the same people by name, the same roles, the
 * same numbers in Odoo. Nothing stands in for a piece. Work goes through the queue of the database, and time passes by
 * the commands the clock of the server calls. Whoever extends the way adds a step here and says with `theyAgree()`
 * that the picture, the tower and the day say what the records say.
 */
trait TheOneWay
{
    use AsksTheAssistant;
    use EvaluatesModels;
    use SkillWorld;
    use SpendsOnResearch;

    private const string BEGINS = '2026-06-08 07:00:00';

    /** What people of either company do. All of them may look at the books. */
    private const array DOES = [
        'writes' => ['Hind', [P::WORKFORCE_STAFF, P::WORKFORCE_TRAIN, P::WORKFORCE_DESIGN_OFFICE]],
        'appoints' => ['Adel', [P::WORKFORCE_APPOINT, P::WORKFORCE_KNOWLEDGE]],
        'gives' => ['Rana', [P::WORKFORCE_ASSIGN, P::WORKFORCE_SCHEDULE, P::WORKFORCE_USE_AI, P::AI_USE, P::REPORTS_EXPORT, P::WORKFORCE_KNOWLEDGE]],
        'looks' => ['Sami', [P::WORKFORCE_REVIEW]],
        'decides' => ['Noor', [P::WORKFORCE_PLAN, P::WORKFORCE_REVIEW, P::WORKFORCE_ASSIGN]],
        'pays' => ['Omar', [P::WORKFORCE_VIEW_COSTS, P::WORKFORCE_MANAGE_BUDGETS]],
        'governs' => ['Huda', [P::WORKFORCE_GOVERN, P::WORKFORCE_STOP, P::WORKFORCE_VIEW_AUDIT, P::WORKFORCE_APPOINT, P::WORKFORCE_TRAIN]],
    ];

    /** What stands in an address of the office, by the table that keeps it. */
    private const array RECORDS = [
        'approval' => 'approvals', 'deployment' => 'workforce_deployments', 'feedback' => 'workforce_feedback', 'lesson' => 'workforce_lessons', 'meeting' => 'workforce_meetings',
        'message' => 'workforce_messages', 'order' => 'workforce_orders', 'project' => 'workforce_projects', 'result' => 'workforce_deliverables', 'review' => 'workforce_reviews',
        'schedule' => 'workforce_schedules', 'trial' => 'workforce_trials', 'version' => 'workforce_deployment_versions',
    ];

    /** Whatever only reads, but for the rights of the center itself. @return list<string> */
    private static function reads(): array
    {
        return [P::WORKFORCE_VIEW, ...array_values(array_filter(P::all(), static fn (string $one): bool => str_contains($one, '.view') && ! str_starts_with($one, 'workforce.') && ! str_starts_with($one, 'admin.')))];
    }

    /** @var array<string, array<string, User>> by company and what they do */
    private array $people = [];

    /** Whose turn it is: `ours` or `theirs`. */
    private string $at = 'ours';

    /** @var array<string, array<string, mixed>> the picture as it was last read, by company */
    private array $followed = [];

    private ?Throwable $wentWrongElsewhere = null;

    private function openTheWay(): void
    {
        $this->travelTo(self::BEGINS);
        Http::preventStrayRequests();
        Mail::fake();
        Storage::fake('local');
        config(['queue.default' => 'database']);
        $this->openTheOffices();
        $this->aMonthOfBooks(['ours' => '1000.500', 'theirs' => '7777.700', 'gulf' => '100.000', 'riyadh' => '200.000']);

        foreach (['ours', 'theirs'] as $company) {
            foreach (self::DOES as $does => [$name, $rights]) {
                $this->people[$company][$does] = $this->userWith([...self::reads(), ...$rights], [$this->books[$company]->id]);
                $this->people[$company][$does]->forceFill(['name' => $name])->save();
            }
        }

        // Somebody looked at the skills before they are used anywhere, as they are shown there.
        $skills = $this->callAs($this->owner, 'GET', '/api/v1/workforce/center/skills')->assertOk()->json('data.skills');
        $asked = array_map(static fn (array $one): array => array_intersect_key($one, ['key' => 1, 'version' => 1, 'seen' => 1]), array_values(array_filter($skills, static fn (array $one): bool => $one['needs_a_review'])));
        $this->callAs($this->owner, 'POST', '/api/v1/workforce/center/skills/reviews', ['skills' => $asked, 'note' => 'Read one by one'])->assertSuccessful();
    }

    /**
     * A model of a provider that takes money, that says these texts one after another. It is the one thing prepared:
     * whether it may be asked, what it is told and what it costs is for the real pieces to say.
     *
     * @param  list<string>  $says
     */
    private function aModelSays(array $says): void
    {
        if (! isset($this->gateway)) {
            $this->switchTheAssistantOn();
            $this->budgetFor($this->ours, ['paid_sources' => ['scripted']]);
            $this->budgetFor($this->theirs, ['paid_sources' => ['scripted']]);
        }

        $this->answererWith(array_map($this->modelSays(...), $says), app(ToolRegistry::class));
        $this->instance(AiChat::class, new AiChat($this->gateway));
    }

    private function who(string $does): User
    {
        return $this->people[$this->at][$does];
    }

    private function here(): WorkforceOffice
    {
        return $this->at === 'ours' ? $this->oursOffice : $this->theirsOffice;
    }

    private function in(string $company, Closure $do): mixed
    {
        [$before, $this->at] = [$this->at, $company];

        try {
            return $do();
        } finally {
            $this->at = $before;
        }
    }

    /** @param  array<string, mixed>  $with */
    private function asks(string|User $who, string $how, string $where, array $with = []): TestResponse
    {
        $this->nothingIsRemembered();

        return $this->callAs(is_string($who) ? $this->who($who) : $who, $how, '/api/v1/workforce/offices/'.$this->here()->id.'/'.$where, $with);
    }

    /** @param  array<string, mixed>  $with */
    private function does(string|User $who, string $how, string $where, array $with = []): mixed
    {
        $answer = $this->asks($who, $how, $where, $with);
        self::assertContains($answer->status(), [200, 201, 202], $how.' '.$where.': '.$answer->status().' '.mb_substr((string) json_encode($answer->json(), JSON_UNESCAPED_UNICODE), 0, 900));

        return $answer->json('data');
    }

    /** A request and a job begin as they do on the server: nobody is signed in, and no company is chosen from before. */
    private function nothingIsRemembered(): void
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        // A route keeps the controller it made, and the controller what was in scope when it was made.
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
    }

    /**
     * Once the next step of a run is behind it, and before the one after, this happens somewhere else in the house.
     * Whoever carries the run knows nothing of it: what is in scope for them is put away and laid back untouched.
     */
    private function betweenTwoSteps(Closure $do, ?int $of = null): void
    {
        $waits = true;

        WorkforceRunStep::updated(function (WorkforceRunStep $step) use ($do, $of, &$waits): void {
            if (! $waits || $step->state !== WorkforceRunStep::DONE || ($of !== null && (int) DB::table('workforce_runs')->where('id', $step->run_id)->value('order_id') !== $of)) {
                return;
            }

            $waits = false;
            DB::afterCommit(function () use ($do): void {
                $all = fn (?array $put = null): array => $put === null ? $this->instances : $this->instances = $put;
                $before = $all->call($this->app);

                try {
                    $do();
                } catch (Throwable $wrong) {
                    // The run would take it for a fault of its own.
                    $this->wentWrongElsewhere = $wrong;
                } finally {
                    $all->call($this->app, $before);
                    $this->app['auth']->forgetGuards();
                }
            });
        });
    }

    /** The queue takes what waits, as nobody and with nothing chosen, until nothing does. */
    private function theHouseWorks(): void
    {
        for ($taken = 0; $taken < 60 && ($queue = DB::table('jobs')->where('available_at', '<=', now()->getTimestamp())->orderBy('id')->value('queue')) !== null; $taken++) {
            $this->nothingIsRemembered();
            $this->app->instance('request', Request::create('/'));
            $this->artisan('queue:work database --once --queue='.$queue);
        }

        if ($this->wentWrongElsewhere !== null) {
            throw $this->wentWrongElsewhere;
        }

        self::assertSame([], DB::table('failed_jobs')->pluck('exception')->map(static fn (string $one): string => mb_substr($one, 0, 600))->all());
    }

    /** What the clock of the server calls within five minutes, and what waits is done. */
    private function theClockComesBy(int $minutes = 1): void
    {
        $this->travel($minutes)->minutes();

        foreach (['turns', 'orders', 'governance', 'projects', 'desks', 'quality'] as $one) {
            $this->artisan('premier:workforce-'.$one)->assertSuccessful();
        }

        $this->theHouseWorks();
    }

    /**
     * From a role in the studio to a desk: written, tried on its curriculum, sent on, approved with a password by
     * somebody who wrote none of it, and set to work.
     *
     * @return array<string, mixed> the employee as the page of its shows it
     */
    private function comesToWork(string $role, string $by = 'appoints', string $state = 'active', array $terms = [], array $as = []): array
    {
        $one = $this->does('writes', 'POST', 'employees', $as + ['role' => $role, 'place' => ['responsible_user_id' => $this->who('gives')->id, 'reviewer_user_id' => $this->who('looks')->id, 'manager_user_id' => $this->who('decides')->id]] + ($terms === [] ? [] : ['terms' => $terms]));
        [$at, $version] = ['deployments/'.$one['id'], 'versions/'.$one['open_version']['id']];
        $this->does('writes', 'POST', $at.'/moves', ['to' => 'testing', 'lock_version' => $one['lock_version']]);
        $this->isTried($one['id'], $one['open_version']['id']);
        $this->does('writes', 'POST', $at.'/moves', ['to' => 'in_review', 'lock_version' => $this->does('writes', 'GET', $at)['lock_version']]);
        $this->isApproved($version, $by);
        $this->does($by, 'POST', $at.'/moves', ['to' => $state, 'lock_version' => $this->does($by, 'GET', $at)['lock_version']]);

        return $this->does('gives', 'GET', $at);
    }

    /**
     * Somebody who came to work before the story begins, by the terms their role brings. The way through the studio is
     * told once, in the whole way, and takes its time.
     *
     * @param  array<string, mixed>  $terms
     * @param  int|null  $asIn  the same shared one, who has this desk elsewhere
     * @return array<string, mixed> the employee as the page of its shows it
     */
    private function isAtWorkAlready(string $role, array $terms = [], bool $isShared = false, ?int $asIn = null): array
    {
        $template = TemplateCatalogue::get($role) ?? self::fail('no role '.$role);
        $one = $this->employ($this->here(), $terms + $template->terms(), ['template_key' => $role, 'template_version' => $template->version] + ($isShared ? ['kind' => WorkforceEmployee::SHARED] : []), $asIn === null ? null : WorkforceEmployee::query()->whateverTheOffice()->findOrFail(DB::table('workforce_deployments')->where('id', $asIn)->value('employee_id')));
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);
        $this->pastTheDoors(fn () => $one->forceFill([
            'level' => $template->terms()['level'], 'at_once' => $template->terms()['limits']['at_once'] ?? $one->at_once,
            'department_id' => DB::table('workforce_departments')->where('office_id', $this->here()->id)->where('key', 'finance')->value('id'),
            'responsible_user_id' => $this->who('gives')->id, 'reviewer_user_id' => $this->who('looks')->id, 'manager_user_id' => $this->who('decides')->id,
        ])->save());
        $this->artisan('premier:workforce-desks');

        return $this->does('gives', 'GET', 'deployments/'.$one->id);
    }

    /** @return array<string, mixed> the trial, once it is over */
    private function isTried(int $employee, int $version): array
    {
        $trial = $this->does('writes', 'POST', "academy/employees/{$employee}/trials", ['version_id' => $version])['id'];
        $this->theHouseWorks();
        $told = $this->does('writes', 'GET', 'academy/trials/'.$trial);
        self::assertSame('ended', $told['state']['key']);

        return $told;
    }

    private function isApproved(string $version, string $by = 'appoints'): void
    {
        $read = $this->does($by, 'GET', $version);
        $this->does($by, 'POST', $version.'/approve', ['digest' => $read['digest'], 'lock_version' => $read['lock_version']]);
    }

    /**
     * What the picture, the tower and the day of this company say is what its records say, each reckoned here from the
     * tables alone; asked for it, each number of the tower is held against the list behind it. Whoever followed the picture by its events since the last time has the same picture.
     */
    private function theyAgree(string $when, bool $everyList = false, string|User $reader = 'gives'): void
    {
        $office = (int) $this->here()->id;
        $whose = is_string($reader) ? '' : $reader->id;
        $orders = DB::table('workforce_orders')->where('office_id', $office)->pluck('stage', 'id')->all();
        $staff = DB::table('workforce_deployments')->where('office_id', $office)->pluck('state', 'id')->all();
        $settled = ['completed', 'closed', 'cancelled'];
        $of = static fn (array $in): int => count(array_filter($orders, static fn (string $one): bool => in_array($one, $in, true)));

        $now = $this->does($reader, 'GET', 'now');
        $figures = array_column($now['figures'], null, 'id');
        $atWork = array_keys(array_filter($staff, static fn (string $one): bool => in_array($one, ['active', 'limited'], true)));
        self::assertSame((int) DB::table('workforce_offices')->where('id', $office)->value('last_seq'), $now['seq'], $when);

        foreach ($atWork as $id) {
            self::assertNotSame('off', $figures['d'.$id]['state'] ?? 'off', "{$when}: d{$id} is at work and not in the picture");
        }

        $alive = DB::table('workforce_runs')->where('office_id', $office)->where('state', 'running')->pluck('deployment_id')->all();
        self::assertEqualsCanonicalizing(array_map(static fn ($id): string => 'd'.$id, $alive), array_values(array_column(array_filter($now['figures'], static fn (array $one): bool => $one['being'] === 'ai' && $one['state'] === 'working'), 'id')), $when);

        if (isset($this->followed[$this->at.$whose])) {
            $before = $this->followed[$this->at.$whose];
            $came = $this->does($reader, 'GET', "events?after={$before['seq']}&known={$before['known']}");
            $seen = $came['resync'] ? $figures : array_diff_key(array_replace(array_column($before['figures'], null, 'id'), array_column($came['figures'], null, 'id')), array_flip($came['gone']));
            ksort($seen);
            ksort($figures);
            self::assertEquals(self::withoutMoments($figures), self::withoutMoments($seen), $when.': the picture that was followed');
        }

        $this->followed[$this->at.$whose] = $now;
        $counts = $this->does($reader, 'GET', 'tower')['counts'];
        self::assertSame([
            'at_work' => count($atWork), 'open' => count($orders) - $of($settled), 'running' => $of(['running', 'stopping']), 'queued' => $of(['queued', 'retry_scheduled']), 'needs_answer' => $of(['needs_answer']),
            'needs_approval' => $of(['needs_approval']), 'in_review' => $of(['in_review']),
        ], ['at_work' => $counts['employees']['at_work']] + array_intersect_key($counts['work'], array_flip(['open', 'running', 'queued', 'needs_answer', 'needs_approval', 'in_review'])), $when.': the tower');

        foreach ($everyList ? $counts : [] as $group => $some) {
            foreach ($some as $key => $count) {
                $list = $this->asks($reader, 'GET', "tower/{$group}.{$key}?per_page=100")->assertOk();
                self::assertSame([$count, $count], [$list->json('meta.total'), count($list->json('data'))], "{$when}: {$group}.{$key}");
            }
        }

        $day = $this->does($reader, 'GET', 'day');
        self::assertSame([$counts['work']['open'], $counts['work']['late'], $counts['work']['done_today'], $counts['work']['failed_today']], [$day['counts']['open'], $day['counts']['late'], $day['counts']['finished'], $day['counts']['failed']], $when.': the day');
        self::assertEqualsCanonicalizing(array_keys(array_diff($orders, $settled)), array_column($day['open'], 'order'), $when);
    }

    /** @param  array<string, array<string, mixed>>  $figures */
    private static function withoutMoments(array $figures): array
    {
        return array_map(static fn (array $one): array => array_diff_key($one, ['last_heard' => 1]), $figures);
    }

    /** What waits to be looked at is looked at by whoever it was given to, as it was read. @param  list<array<string, mixed>>  $findings */
    private function looksAt(int $order, string $verdict = 'accepted', array $findings = [], string $as = 'looks'): void
    {
        $waiting = $this->does($as, 'GET', "quality/reviews?state=waiting&order={$order}");
        self::assertCount(1, $waiting, 'one look waits for work '.$order);
        $review = $this->does($as, 'GET', 'quality/reviews/'.$waiting[0]['id']);
        self::assertContains('give', $review['may'], (string) json_encode($review['why_not']));
        $this->does($as, 'POST', "quality/reviews/{$review['id']}/give", ['verdict' => $verdict, 'seen' => $review['lock_version'], 'digest' => $review['digest'], 'findings' => $findings]);
    }

    /**
     * Every page of the office that opens without choosing anything, and every page of a record that is there, answers;
     * none of it holds a word or a figure of the other company, and no record of the other is there by its number.
     *
     * @param  list<string>  $ofTheOther  what only the other company has
     */
    private function everyPageAnswers(array $ofTheOther): void
    {
        [$office, $other] = [(int) $this->here()->id, (int) ($this->at === 'ours' ? $this->theirsOffice : $this->oursOffice)->id];
        $all = $this->userWith(array_values(array_filter(P::all(), static fn (string $one): bool => ! str_starts_with($one, 'admin.'))), [$this->books[$this->at]->id]);
        $begins = 'api/v1/workforce/offices/{office}/';
        $opened = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), $begins)) {
                continue;
            }

            $where = substr($route->uri(), strlen($begins));
            $names = $route->parameterNames();
            $table = self::RECORDS[$names[1] ?? ''] ?? null;

            if (count($names) > 2 || (count($names) === 2 && $table === null)) {
                continue;
            }

            $column = $table === 'approvals' ? 'workforce_office_id' : 'office_id';
            $ids = $table === null ? [null] : DB::table($table)->where($column, $office)->pluck('id')->all();

            // The first and the newest of many stand for the others.
            foreach ($ids === [] ? [] : array_unique([reset($ids), end($ids)]) as $id) {
                $page = str_replace('{'.($names[1] ?? '').'}', (string) $id, $where);
                $answer = $this->asks($all, 'GET', $page);
                self::assertLessThan(500, $answer->status(), $page.': '.mb_substr((string) $answer->getContent(), 0, 600));
                self::assertTrue($id === null || $answer->status() !== 404, $page.' is not there');
                $opened += $answer->status() === 200 ? 1 : 0;

                foreach ($ofTheOther as $word) {
                    self::assertFalse(str_contains((string) $answer->getContent(), $word), "{$page} says {$word}");
                }
            }

            foreach ($table === null ? [] : array_slice(DB::table($table)->where($column, $other)->pluck('id')->all(), 0, 1) as $id) {
                $page = str_replace('{'.$names[1].'}', (string) $id, $where);
                self::assertSame(404, $this->asks($all, 'GET', $page)->status(), $page.' is of the other company');
            }
        }

        self::assertGreaterThan(80, $opened);
    }

    private function stands(int $order): string
    {
        return $this->does('gives', 'GET', 'orders/'.$order)['stage'];
    }
}
