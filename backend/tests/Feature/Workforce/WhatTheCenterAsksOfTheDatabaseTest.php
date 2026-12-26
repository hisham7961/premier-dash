<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Governance\ApprovalNotices;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Quality\Measures;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\User;
use App\Models\WorkforceCurriculum;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceExercise;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceQualityRule;
use App\Models\WorkforceSchedule;
use App\Models\WorkforceTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/**
 * A page of the center asks the database as often in an office of many as in an office of few: whatever it says of each
 * employee, piece of work, request, stop, schedule, test or colleague is looked up for all of them together.
 */
final class WhatTheCenterAsksOfTheDatabaseTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private const FEW = 3;

    private const MORE = 12;

    /** Somebody new brings a word or two of their own: a department that is named, a state nothing had before. */
    private const AT_THE_MOST = 4;

    protected function setUp(): void
    {
        parent::setUp();
        // What the platform keeps for some seconds (its languages, its services) must not run out between two countings.
        $this->freezeTime();
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_ASSIGN]);
    }

    #[Test]
    public function a_page_asks_no_more_in_an_office_of_many(): void
    {
        $pages = [
            'academy', 'academy/curricula', 'approvals', 'approvals?for=me', 'costs/budgets/choices', 'day', 'emergency', 'emergency/targets', 'employees', 'governance/choices',
            'health', 'layout', 'methods', 'now', 'orders', 'organisation', 'people', 'people/candidates', 'performance', 'quality/advice', 'schedules', 'studio/approvers/candidates', 'studio/proposals',
            'tasks', 'tasks/board', 'tower', 'tower/work.in_review', 'whom', '/api/v1/workforce/mine/approvals', '/api/v1/workforce/mine/houses', '/api/v1/workforce/mine/tower', '/api/v1/auth/me',
        ];
        $this->fill(self::FEW);
        // What an office lays out once, at its first opening, is not counted.
        array_map($this->asked(...), $pages);
        $few = array_map($this->asked(...), $pages);
        $this->fill(self::MORE);
        array_map($this->asked(...), $pages);
        $grew = [];

        foreach ($pages as $i => $page) {
            $many = $this->asked($page);
            $many > $few[$i] + self::AT_THE_MOST && $grew[] = "{$page}: {$few[$i]} with few, {$many} with many";
        }

        self::assertSame([], $grew);
    }

    /** Every list of tasks of the older pages asks it, and nothing kept what it read from one office to the next. */
    #[Test]
    public function the_offices_open_to_a_reader_are_found_with_as_many_questions_however_many_there_are(): void
    {
        $asks = fn (): int => $this->queries(fn () => self::assertNotSame([], OfficesInReach::of($this->insider->fresh(['role', 'permissionOverrides']))));
        $asks();
        $few = $asks();

        foreach ([[$this->ours, $this->ownBooks], [$this->twoBooks, $this->ownBooks], [$this->ours, $this->planned]] as $n => $companies) {
            $this->putOffice(app(OfficeDesk::class)->forGroup($companies, ['en' => "Group {$n}", 'ar' => "مجموعة {$n}"], $this->owner)[0], WorkforceOffice::ON);
        }

        self::assertSame($few, $asks());
    }

    #[Test]
    public function an_office_more_beside_the_others_asks_a_few_questions_and_not_the_whole_tower_again(): void
    {
        $place = Jurisdiction::query()->create(['code' => 'ZY', 'country_code' => 'ZY', 'level' => 'country', 'name' => 'Country ZY', 'name_ar' => 'بلد', 'timezone' => 'Asia/Kuwait']);
        $asks = [];

        foreach ([1, 4, 12] as $many) {
            $reader = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS], []);

            foreach (range(1, $many) as $n) {
                $company = $this->legalEntity(null, ['name' => "Number {$n} of {$many}", 'jurisdiction_id' => $place->id]);
                $this->letInto($reader, $company);
                $office = $this->putOffice(app(OfficeDesk::class)->forCompany($company, $this->owner), WorkforceOffice::ON);
                $this->order($office, $this->employ($office), ['stage' => 'failed', 'stage_reason' => 'went_wrong', 'stage_at' => now()]);
            }

            $read = fn () => $this->callAs($reader, 'GET', '/api/v1/workforce/mine/tower')->assertOk()->assertJsonCount($many, 'data.offices')->assertJsonPath('data.offices.0.counts.work.stuck', 1);
            $read();
            $asks[$many] = $this->queries($read);
        }

        // Beside what one office asks, each more asks its company and books, its approvals, its counts and its cost: 46, 64 and 112 when it was written.
        self::assertLessThanOrEqual(6, ($asks[4] - $asks[1]) / 3);
        self::assertLessThanOrEqual(6, ($asks[12] - $asks[4]) / 8);
        self::assertLessThanOrEqual(46 + self::AT_THE_MOST, $asks[1]);
    }

    #[Test]
    public function the_people_told_of_a_request_are_looked_up_together(): void
    {
        $this->fill(self::FEW);
        $request = Approval::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $count = fn (): int => $this->queries(fn () => $this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/approvals/{$request->id}")->assertOk());
        $count();
        $few = $count();
        $this->fill(self::MORE);
        $count();

        self::assertLessThanOrEqual($few + self::AT_THE_MOST, $count());
    }

    #[Test]
    public function who_can_answer_a_request_is_found_among_many_with_as_many_questions_as_among_few(): void
    {
        $this->fill(1);
        $waiting = Approval::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $tells = function () use ($waiting): int {
            $waiting->newQueryWithoutScopes()->whereKey($waiting->id)->update(['requested_at' => now()]);

            return $this->queries(fn () => self::assertSame(1, app(ApprovalNotices::class)->tell()));
        };
        $looksOn = fn (int $many): array => array_map(fn (): User => $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), range(1, $many));
        $looksOn(self::FEW);
        $tells();
        $few = $tells();
        $looksOn(self::MORE);

        self::assertLessThanOrEqual($few + self::AT_THE_MOST, $tells());
    }

    #[Test]
    public function the_measures_of_a_month_are_counted_with_one_reading_of_its_work(): void
    {
        $month = now()->startOfMonth()->addDays(10)->setTime(9, 0);
        // What a month was is kept once and for good, so each is a month of its own.
        $keeps = function (int $many) use (&$month): int {
            $this->travelTo($month);
            $this->fill($many);
            $this->travelTo($month = $month->copy()->addMonth());
            $kept = DB::table('workforce_measures')->count();
            $asked = $this->queries(fn (): mixed => $this->pastTheDoors(fn (): int => app(Measures::class)->keepTheMonth($this->oursOffice->fresh())));
            self::assertGreaterThan($kept, DB::table('workforce_measures')->count());

            return $asked;
        };
        $keeps(1);
        $few = $keeps(self::FEW);

        self::assertLessThanOrEqual($few + self::AT_THE_MOST, $keeps(self::MORE));
    }

    private function asked(string $page): int
    {
        return $this->queries(fn () => $this->callAs($this->owner, 'GET', str_starts_with($page, '/') ? $page : "/api/v1/workforce/offices/{$this->oursOffice->id}/{$page}")->assertOk());
    }

    private function queries(\Closure $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        $asked = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $asked;
    }

    /** So many more employees, each with work in every state, and as many people who may answer for it. */
    private function fill(int $many): void
    {
        foreach (range(1, $many) as $i) {
            $office = $this->oursOffice;
            $person = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_REVIEW], [$this->books['ours']->id]);
            $one = $this->employ($office, as: ['name_en' => 'Number '.Str::random(6), 'template_key' => 'financial_analyst', 'template_version' => 1]);
            $asks = $this->order($office, $one, ['stage' => 'needs_approval', 'stage_reason' => 'it_spends', 'stage_at' => now()], $person);
            $done = $this->order($office, $one, ['stage' => 'completed', 'stage_at' => now()], $person);
            $this->order($office, $one, ['stage' => 'failed', 'stage_reason' => 'went_wrong', 'stage_at' => now()], $person);
            $this->order($office, $one, ['stage' => 'in_review', 'stage_at' => now()], $person);
            $this->pastTheDoors(fn () => $this->around($one, $person, $asks, $done));
        }
    }

    private function around(WorkforceDeployment $one, User $person, WorkforceOrder $asks, WorkforceOrder $done): void
    {
        $here = ['office_id' => $one->office_id];
        $moment = now()->subHour();
        $one->forceFill(['reviewer_user_id' => $person->id, 'responsible_user_id' => $person->id])->save();
        WorkforcePerson::query()->create($here + ['user_id' => $person->id]);
        Approval::query()->forceCreate([
            'operation' => 'workforce.work.approve', 'subject_type' => $asks->getMorphClass(), 'subject_id' => $asks->id, 'subject_version' => (string) $asks->plan_version, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id,
            'payload' => ['office' => (int) $one->office_id, 'order' => (int) $asks->id, 'deployment' => (int) $one->id, 'acts' => ['spend'], 'level' => 2], 'payload_digest' => hash('sha256', (string) $asks->id),
            'status' => Approval::PENDING, 'requested_by' => $person->id, 'requested_at' => $moment, 'idempotency_key' => 'asked:'.$asks->id,
        ]);

        foreach ([null, $moment] as $lifted) {
            WorkforceHold::query()->forceCreate($here + ['scope' => WorkforceHold::EMPLOYEE, 'kind' => WorkforceHold::PAUSE, 'deployment_id' => $one->id, 'why' => 'The list is being cleaned up.', 'asked_by' => $person->id, 'asked_at' => $moment, 'confirmed_at' => $moment, 'ran' => [],
                'lifted_at' => $lifted, 'lifted_by' => $lifted === null ? null : $person->id]);
        }

        WorkforceSchedule::query()->forceCreate($here + ['does' => 'work', 'deployment_id' => $one->id, 'on_behalf_of' => $person->id, 'names' => ['en' => 'What is usual', 'ar' => 'العمل المعتاد'], 'every' => 'day', 'at' => '08:00', 'skill_key' => 'open_task', 'state' => 'on', 'state_at' => $moment,
            'zone' => 'Asia/Kuwait', 'next_at' => now()->addHours(5), 'last_order_id' => $done->id, 'last_slot' => now()->subDay()->toDateString(), 'last_came_to' => 'given', 'last_at' => $moment]);
        WorkforceTrial::query()->forceCreate($here + ['deployment_id' => $one->id, 'version_id' => $one->version_id, 'digest' => $one->version->digest, 'curriculum' => 'financial_analyst', 'curriculum_version' => '1', 'is_whole' => true, 'state' => WorkforceTrial::ENDED, 'passed' => true,
            'right_count' => 3, 'wrong_count' => 0, 'not_run_count' => 0, 'asked_by' => $person->id, 'asked_at' => $moment, 'began_at' => $moment, 'ended_at' => $moment, 'holds_until' => now()->addYear(), 'covers' => []]);
        $exercise = WorkforceExercise::query()->forceCreate($here + ['kind' => 'arithmetic', 'skill' => 'financial_analysis', 'title' => 'One of ours', 'expects' => [['at' => 'answer', 'is' => '3']], 'reckoning' => 'By hand', 'made_by' => $person->id]);
        WorkforceCurriculum::query()->forceCreate($here + ['title_en' => 'What we teach', 'exercises' => [$exercise->id], 'materials' => [], 'comes_first' => [], 'made_by' => $person->id]);
        $made = WorkforceDeliverable::query()->create($here + ['order_id' => $done->id, 'number' => 1, 'content' => [], 'digest' => str_repeat('a', 64), 'plan_version' => 1, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'state' => 'passed', 'checked_at' => $moment, 'settled_at' => $moment]);
        DB::table('workforce_checks')->insert($here + ['order_id' => $done->id, 'deliverable_id' => $made->id, 'gate' => (string) Str::uuid(), 'moment' => 'after', 'key' => 'has_its_sources', 'state' => 'passed', 'severity' => 'material', 'plan_version' => 1, 'list_version' => 1, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'saw' => '{}', 'created_at' => $moment]);
        WorkforceQualityRule::query()->where($here)->exists() || WorkforceQualityRule::query()->forceCreate($here + ['number' => 1, 'body' => [], 'why' => 'To begin with', 'made_by' => $person->id]);
    }
}
