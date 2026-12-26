<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Domain\Access\Permissions;
use App\Jobs\Workforce\CarryARun;
use App\Jobs\Workforce\FollowAProject;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Jobs\Workforce\TakeUpAgain;
use App\Jobs\Workforce\TryAnEmployee;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use App\Models\WorkforceReview;
use App\Models\WorkforceRun;
use App\Models\WorkforceTrial;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;
use Throwable;

/**
 * What the queue and the clock carry on by themselves, long after somebody asked for it: every job and every round of
 * the center, with the rights of whoever asked taken away while it waited, and beside offices it is not of.
 */
final class WhatWaitsInTheQueueOfAnOfficeTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    /** What is there only where somebody worked, looked, was paid or was told. */
    private const MADE = ['workforce_deliverables', 'workforce_run_steps', 'workforce_skill_uses', 'workforce_paid_answers', 'workforce_messages', 'ai_spend', 'tasks', 'approvals', 'report_exports', 'ai_attachments'];

    private User $asked;

    /** @var array<int, int> */
    private array $trialOf = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
        $this->asked = $this->holds('ours', 'gulf', 'riyadh');
        $this->fillOffice($this->groupOffice, 100_000, $this->asked);
        $this->fillOffice($this->oursOffice, 200_000, $this->asked);
        $this->fillOffice($this->theirsOffice, 300_000);
        $this->pastTheDoors(function (): void {
            // Everything that a job takes up waits for one.
            WorkforceRun::query()->update(['state' => WorkforceRun::QUEUED, 'outcome' => null, 'ended_at' => null, 'not_before' => null, 'lease' => null, 'lease_until' => null]);
            WorkforceReview::query()->each(fn (WorkforceReview $one) => $one->forceFill(['reviewer_deployment_id' => $this->rowOf[$one->office_id]['colleague'], 'reviewer_user_id' => null, 'level' => 'reviewer', 'qualification' => null, 'answers_to' => $this->asked->id])->save());
            WorkforceHold::query()->whereNull('lifted_at')->update(['lifted_at' => now(), 'lifted_by' => $this->owner->id]);
            // Its work cannot go on, and nobody told the project yet.
            WorkforceOrder::query()->whereKey(array_column($this->rowOf, 'workforce_orders'))->update(['stage' => 'blocked', 'stage_reason' => 'costs_are_missing']);
            // What came of a trial is never changed, so another one is asked for beside it.
            foreach (DB::table('workforce_trials')->orderBy('id')->get()->unique('office_id') as $ended) {
                $row = array_intersect_key((array) $ended, array_flip(['office_id', 'deployment_id', 'version_id', 'digest', 'curriculum', 'curriculum_version', 'is_whole', 'asked', 'covers', 'asked_by', 'asked_at']));
                $this->trialOf[(int) $ended->office_id] = (int) DB::table('workforce_trials')->insertGetId($row + ['state' => WorkforceTrial::ASKED]);
            }
            WorkforceProject::query()->each(fn (WorkforceProject $one) => $one->forceFill(['state' => 'running', 'whole_id' => $this->rowOf[$one->office_id]['workforce_orders'], 'plan_id' => DB::table('workforce_plans')->where('project_id', $one->id)->value('id')])->save());
        });
    }

    /** @return array<class-string, Closure(int): object> every job of the center, over the record of an office */
    private static function jobs(): array
    {
        return [
            CarryARun::class => static fn (): object => new CarryARun,
            FollowAProject::class => static fn (int $record): object => new FollowAProject($record),
            LookAsAReviewer::class => static fn (int $record): object => new LookAsAReviewer($record),
            TakeUpAgain::class => static fn (): object => new TakeUpAgain(null),
            TryAnEmployee::class => static fn (int $record): object => new TryAnEmployee($record),
        ];
    }

    private function carry(object $job): void
    {
        $this->app->call([$job, 'handle']);
    }

    #[Test]
    public function every_job_of_the_center_is_tried_here(): void
    {
        $there = array_map(static fn (string $file): string => 'App\\Jobs\\Workforce\\'.basename($file, '.php'), (array) glob(app_path('Jobs/Workforce/*.php')));

        $this->assertEqualsCanonicalizing($there, array_keys(self::jobs()));
    }

    /** A job knows a number and nothing else. */
    #[Test]
    public function a_job_over_the_record_of_one_office_touches_no_other(): void
    {
        $moved = [];

        foreach (self::jobs() as $class => $job) {
            if (in_array($class, [CarryARun::class, TakeUpAgain::class], true)) {
                // They take what waits, wherever: held to the office of its own in the next test.
                continue;
            }

            DB::beginTransaction();
            $before = [self::rowsOfOffice($this->groupOffice), self::rowsOfOffice($this->theirsOffice)];
            $ours = self::rowsOfOffice($this->oursOffice);
            $this->carry($job($class === TryAnEmployee::class ? $this->trialOf[$this->oursOffice->id] : 200_001));
            $this->assertSame($before, [self::rowsOfOffice($this->groupOffice), self::rowsOfOffice($this->theirsOffice)], $class);
            $moved[$class] = $ours !== self::rowsOfOffice($this->oursOffice);
            DB::rollBack();
        }

        $this->assertSame(array_fill_keys(array_keys($moved), true), $moved, 'Each found its record.');
    }

    /** Taken away while it waited: nobody works, looks, pays, tells or opens anything for them. */
    #[Test]
    public function a_job_and_a_round_of_the_clock_make_nothing_for_somebody_who_lost_the_right_while_it_waited(): void
    {
        $right = static fn (string $one): int => (int) DB::table('permissions')->where('key', $one)->value('id');
        $office = $this->groupOffice;
        $rounds = array_values(array_filter(array_keys(Artisan::all()), static fn (string $one): bool => str_starts_with($one, 'premier:workforce-')));
        $this->assertGreaterThan(8, count($rounds));
        $made = [];
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $one) use (&$logged): void {
            $logged[] = $one->message.' '.json_encode(array_map(static fn (mixed $what): mixed => $what instanceof Throwable ? $what->getMessage() : $what, $one->context), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        });

        foreach ([
            'nothing' => static fn (): null => null,
            'one of its companies' => fn () => $this->asked->companies()->detach($this->books['ours']->id),
            'the right to the office of a group' => fn () => $this->asked->permissionOverrides()->detach($right(Permissions::WORKFORCE_VIEW_GROUP)),
            'the right to the center' => fn () => $this->asked->permissionOverrides()->detach($right(Permissions::WORKFORCE_VIEW)),
            'the account' => fn () => $this->asked->forceFill(['is_active' => false])->save(),
            'the office' => fn () => $this->putOffice($office->refresh(), WorkforceOffice::OFF),
        ] as $what => $taken) {
            DB::beginTransaction();
            $taken();
            $before = $this->madeIn($office);

            foreach (self::jobs() as $class => $job) {
                $this->carry($job($class === TryAnEmployee::class ? $this->trialOf[$office->id] : 100_001));
            }

            foreach ($rounds as $round) {
                Artisan::call($round);
            }

            // Whoever answers for the office may hear of it. Whoever lost it does not.
            $made[$what] = [array_filter($this->madeIn($office), static fn (int $now, string $table): bool => $now > $before[$table], ARRAY_FILTER_USE_BOTH), $this->asked->is_active ? $this->toldOf($office) : 0];
            DB::rollBack();
            $this->asked->refresh();
        }

        // What is written down for whoever keeps the machines says numbers and reasons, and no word of an office.
        $this->assertSame([], array_values(array_filter($logged, static fn (string $one): bool => preg_match('/Invented|Layla|Omar|Sara|Harbour/u', $one) === 1)));
        $this->assertNotSame([[], 0], $made['nothing'], 'With every right there is work to be done.');
        unset($made['nothing']);
        $this->assertSame(array_fill_keys(array_keys($made), [[], 0]), $made);
    }

    /** @return array<string, int> */
    private function madeIn(WorkforceOffice $office): array
    {
        return array_combine(self::MADE, array_map(static fn (string $table): int => match (true) {
            $table === 'approvals' => DB::table($table)->where('workforce_office_id', $office->id)->count(),
            str_starts_with($table, 'workforce_') => DB::table($table)->where('office_id', $office->id)->count(),
            default => DB::table($table)->when($table === 'ai_spend', static fn ($all) => $all->where('module', 'workforce'))->count(),
        }, self::MADE));
    }

    /** What whoever asked is told of that office. */
    private function toldOf(WorkforceOffice $office): int
    {
        $this->app->forgetScopedInstances();
        $this->signIn($this->asked);

        return count(array_filter((array) $this->ask('GET', '/api/v1/notifications?companies=all')->json('data'), static fn (array $one): bool => (int) ($one['data']['office_id'] ?? 0) === (int) $office->id));
    }
}
