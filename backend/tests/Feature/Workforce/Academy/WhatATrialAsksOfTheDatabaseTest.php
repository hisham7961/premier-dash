<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/**
 * Trying an employee is a job of its own that asks its rights again at every step of every answer. Within one step they
 * are read once, and who else works or looks on in the office changes nothing in what a trial asks.
 */
final class WhatATrialAsksOfTheDatabaseTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** What one answer may ask: every right at every moment of use, the figure itself, its evidence and its papers. */
    private const AN_ANSWER = 420;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW, P::WORKFORCE_TRAIN]);
        $versions = array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all());
        self::assertSame([], app(SkillRegister::class)->review($versions, 'Invented', $this->owner));
    }

    #[Test]
    public function a_trial_asks_as_often_in_an_office_of_many_and_reads_a_right_once_in_one_step(): void
    {
        $version = $this->inTesting('financial_analyst');
        $this->asked($version);
        [$few, $answers] = $this->asked($version);

        foreach (range(1, 8) as $i) {
            $this->employ($this->oursOffice, as: ['name_en' => 'Number '.$i]);
            $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id, $this->books['gulf']->id]);
        }

        [$many, $again] = $this->asked($version);
        self::assertGreaterThan(10, $answers);
        self::assertSame($answers, $again);
        self::assertLessThanOrEqual($few + 4, $many);
        self::assertLessThan(self::AN_ANSWER * $answers, $many, "{$few} and {$many} questions for {$answers} answers");
    }

    /** @return array{int, int} how often it asked, and how many answers it gave */
    private function asked(WorkforceDeploymentVersion $version): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(Trials::class)->run($version, [], $this->insider);
        $asked = count(DB::getQueryLog());
        DB::disableQueryLog();
        $trial = $this->pastTheDoors(static fn (): WorkforceTrial => WorkforceTrial::query()->where('version_id', $version->id)->orderByDesc('id')->firstOrFail());
        self::assertSame(WorkforceTrial::ENDED, $trial->state, (string) $trial->why);

        return [$asked, $trial->right_count + $trial->wrong_count + $trial->not_run_count];
    }

    private function inTesting(string $role): WorkforceDeploymentVersion
    {
        $at = "/api/v1/workforce/offices/{$this->oursOffice->id}";
        $this->callAs($this->insider, 'POST', $at.'/departments', ['keys' => [TemplateCatalogue::all()[$role]->department]])->assertCreated();
        $made = $this->callAs($this->insider, 'POST', $at.'/employees', ['role' => $role, 'place' => ['reviewer_user_id' => $this->insider->id, 'manager_user_id' => $this->owner->id]])->assertCreated()->json('data');
        $this->callAs($this->insider, 'POST', "{$at}/deployments/{$made['id']}/moves", ['to' => 'testing', 'lock_version' => $made['lock_version']])->assertOk();

        return $this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($made['open_version']['id']));
    }
}
