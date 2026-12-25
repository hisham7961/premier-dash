<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Tower;

use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

final class ProjectsInTheTowerTest extends TestCase
{
    use RefreshDatabase;
    use RhythmOfAnOffice;

    /** What the parts of a project stand under, and what came of it. */
    private WorkforceOrder $whole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheRhythm();
        // Eleven in the evening of the 13th in UTC, and the 14th in Kuwait already.
        $this->travelTo(CarbonImmutable::parse('2027-07-14 02:00', 'Asia/Kuwait'));
        $this->whole = $this->queued($this->oursOffice, for: $this->analyst);
        $this->theClockLooks();
        $this->aWorkerComes();
    }

    private function project(WorkforceOffice $office, string $state, array $as = []): WorkforceProject
    {
        // One that began has the whole its parts stand under, one that ended has its result, and one that is stuck says why.
        $as += in_array($state, [WorkforceProject::RUNNING, WorkforceProject::STUCK, WorkforceProject::TO_DECIDE, WorkforceProject::COMPLETED], true) ? ['whole_id' => $this->whole->id] : [];
        $as += in_array($state, [WorkforceProject::TO_DECIDE, WorkforceProject::COMPLETED], true) ? ['result_id' => $this->results($this->whole)->first()->id] : [];
        $as += $state === WorkforceProject::STUCK ? ['why' => 'nobody_can'] : [];

        return $this->pastTheDoors(fn (): WorkforceProject => WorkforceProject::query()->create($as + [
            'office_id' => $office->id, 'title' => 'A project that is '.$state, 'request' => 'Look at it', 'state' => $state, 'state_at' => now()->utc(), 'asked_by' => $this->insider->id, 'responsible_user_id' => $this->insider->id, 'dedupe_key' => 'p'.random_int(1, PHP_INT_MAX),
        ]));
    }

    #[Test]
    public function projects_are_counted_with_the_list_behind_each_number_and_by_the_day_of_the_company(): void
    {
        $late = $this->project($this->oursOffice, WorkforceProject::RUNNING, ['due_on' => '2027-07-13']);
        $this->project($this->oursOffice, WorkforceProject::STUCK, ['due_on' => '2027-07-14']);
        $this->project($this->oursOffice, WorkforceProject::PROPOSED);
        $this->project($this->oursOffice, WorkforceProject::TO_DECIDE);
        $done = $this->project($this->oursOffice, WorkforceProject::COMPLETED, ['due_on' => '2027-07-01', 'state_at' => CarbonImmutable::parse('2027-07-13 21:30', 'UTC')]);
        $this->project($this->oursOffice, WorkforceProject::COMPLETED, ['state_at' => CarbonImmutable::parse('2027-07-13 20:30', 'UTC')]);
        $this->project($this->theirsOffice, WorkforceProject::PROPOSED);

        $at = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/tower';
        self::assertSame(['open' => 4, 'stuck' => 1, 'to_decide' => 2, 'late' => 1, 'finished_today' => 1], $this->callAs($this->insider, 'GET', $at)->assertOk()->json('data.counts.projects'));

        foreach (['late' => $late, 'finished_today' => $done] as $key => $one) {
            $list = $this->callAs($this->insider, 'GET', $at.'/projects.'.$key)->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
            self::assertSame([$one->id, $one->title, $one->state, '/workforce/projects/'.$one->id.'?office='.$this->oursOffice->id], [$list['id'], $list['title']['ar'], $list['state'], $list['to']]);
        }
        $this->callAs($this->stranger, 'GET', $at.'/projects.open')->assertNotFound();
    }
}
