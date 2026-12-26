<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\Practice\BooksOfInvention;
use App\Domain\Workforce\Academy\Place\PlaceIsNotThere;
use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** A test counts for whom it was asked, as long as it could still be asked for, and every page tells the same of it. */
final class WhatATestCountsForTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW, P::WORKFORCE_TRAIN]);
        app(SkillRegister::class)->review(array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all()), 'Invented', $this->owner);
    }

    #[Test]
    public function the_overview_tells_what_the_page_of_the_employee_tells(): void
    {
        $version = $this->draft('financial_analyst');
        $this->assertSame(0, $this->bothSay($version, 'never_tried', null));
        app(Trials::class)->run($version, [], $this->insider);
        $covers = $this->bothSay($version, null, 'ended');
        $this->assertGreaterThan(0, $covers);

        // An exercise more is asked of whoever is still to begin, so nothing counts until they were tried on it.
        $one = $this->asks('POST', 'academy/exercises', ['kind' => 'arithmetic', 'skill' => 'financial_analysis', 'title' => 'x', 'input' => ['from' => '@last.from', 'to' => '@last.to'], 'expects' => [['at' => 'figure.net_profit', 'is' => '155.000 KWD']], 'reckoning' => 'r'])->assertCreated()->json('data');
        $act = fn (string $what, int $seen): TestResponse => $this->callAs($this->owner, 'POST', "/api/v1/workforce/offices/{$this->oursOffice->id}/academy/exercises/{$one['id']}/act", ['act' => $what, 'why' => 'x', 'confirm' => true, 'lock_version' => $seen])->assertOk();
        $act('approve', $one['lock_version']);
        $this->assertSame(0, $this->bothSay($version, 'curriculum_changed', 'ended'));
        $act('end', $one['lock_version'] + 1);

        // One that could not be run says nothing, and the one before it goes on to count.
        $this->app->bind(BooksOfInvention::class, static fn () => throw new PlaceIsNotThere('place_is_not_there'));
        app(Trials::class)->run($version, [], $this->insider);
        $this->assertSame($covers, $this->bothSay($version, null, 'not_run'));
    }

    #[Test]
    public function a_test_is_not_carried_out_for_somebody_who_may_not_ask_for_it_any_more(): void
    {
        $version = $this->draft('financial_analyst');
        Queue::fake();
        $trainer = fn (): User => $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_TRAIN], [$this->books['ours']->id]);
        $away = [
            'whoever_asked_may_not_any_more' => static fn (User $who): mixed => $who->forceFill(['is_active' => false])->save(),
            'off' => fn (): mixed => $this->putOffice($this->oursOffice, 'off'),
        ];

        foreach ($away as $why => $takeAway) {
            $trial = $this->askedBy($who = $trainer(), $version);
            $takeAway($who);
            app(TrialDesk::class)->carry($trial);
            $this->assertSame(['not_run', $why, []], $this->cameOf($trial));
        }

        $this->putOffice($this->oursOffice, 'on');
        // The right goes while it is under way: it is asked again before the result is kept.
        $trial = $this->askedBy($who = $trainer(), $version);
        $isUnderWay = false;
        User::created(static function () use (&$isUnderWay): void {
            // The invented office is being set up, and what is written there is taken back afterwards.
            $isUnderWay = true;
        });
        User::retrieved(static function (User $one) use ($who, &$isUnderWay): void {
            $isUnderWay && $one->is($who) && $one->is_active = false;
        });
        app(TrialDesk::class)->carry($trial);
        $this->assertTrue($isUnderWay);
        $this->assertSame(['not_run', 'whoever_asked_may_not_any_more', []], $this->cameOf($trial));

        $trial = $this->askedBy($trainer(), $version);
        $this->pastTheDoors(static fn (): int => WorkforceDeploymentVersion::query()->whereKey($version->id)->update(['state' => WorkforceDeploymentVersion::REFUSED]));
        app(TrialDesk::class)->carry($trial);
        $this->assertSame(['not_run', 'version_is_over', []], $this->cameOf($trial));
    }

    #[Test]
    public function a_role_is_told_with_the_skills_it_is_tried_on(): void
    {
        // Counted in the catalogue by hand: the analyst comes with five.
        $told = $this->asks('GET', 'academy/roles/financial_analyst')->assertOk()->json('data');
        $this->assertCount(5, $told['skills']);
        $this->assertSame('financial_analysis', $told['skills'][0]['skill']['key']);
        $this->assertSame([], array_filter($told['skills'], static fn (array $one): bool => $one['exercises'] === []));
        $this->asks('GET', 'academy/roles/nobody')->assertNotFound();
    }

    /** @return int how many skills it covers, where both pages say so and give the same reason */
    private function bothSay(WorkforceDeploymentVersion $version, ?string $why, ?string $last): int
    {
        $row = $this->asks('GET', 'academy')->assertOk()->json('data.0');
        $its = $this->asks('GET', 'academy/employees/'.$version->deployment_id)->assertOk()->json('data.holds');
        $this->assertSame($its, $row['holds']);
        $this->assertSame([$why, $last], [$row['holds']['why']['key'] ?? null, $row['trial']['state']['key'] ?? null]);

        return count($its['covers']);
    }

    private function askedBy(User $who, WorkforceDeploymentVersion $version): int
    {
        return (int) $this->callAs($who, 'POST', "/api/v1/workforce/offices/{$this->oursOffice->id}/academy/employees/{$version->deployment_id}/trials", ['version_id' => $version->id])->assertAccepted()->json('data.id');
    }

    /** @return array{0: string, 1: string|null, 2: list<string>} */
    private function cameOf(int $trial): array
    {
        $one = $this->pastTheDoors(static fn (): WorkforceTrial => WorkforceTrial::query()->findOrFail($trial));

        return [$one->state, $one->why, $one->covers];
    }

    private function draft(string $role): WorkforceDeploymentVersion
    {
        $this->asks('POST', 'departments', ['keys' => [TemplateCatalogue::all()[$role]->department]])->assertSuccessful();
        $made = $this->asks('POST', 'employees', ['role' => $role, 'place' => ['reviewer_user_id' => $this->insider->id, 'manager_user_id' => $this->owner->id]])->assertCreated()->json('data');
        $this->asks('POST', "deployments/{$made['id']}/moves", ['to' => 'testing', 'lock_version' => $made['lock_version']])->assertOk();

        return $this->pastTheDoors(static fn (): WorkforceDeploymentVersion => WorkforceDeploymentVersion::query()->findOrFail($made['open_version']['id']));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($this->insider, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
