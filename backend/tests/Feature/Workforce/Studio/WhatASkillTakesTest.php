<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Studio\Builder;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An employee written from nothing is told every right its skills take, the one of the act they end in as well. Without
 * it the only skill it has is refused in its test, and nobody can see from the studio why.
 */
final class WhatASkillTakesTest extends TestCase
{
    use RefreshDatabase;
    use WritesInAStudio;

    protected function setUp(): void
    {
        parent::setUp();
        $ofTheHouse = app(SkillCatalogue::class);
        $this->openTheStudio();
        $this->instance(SkillCatalogue::class, $ofTheHouse);
    }

    #[Test]
    public function the_right_to_give_work_is_offered_with_the_skill_that_opens_a_task(): void
    {
        $asks = $this->asks($this->writes, 'GET', 'studio/choices')->assertOk()->json('data.asks');

        self::assertEqualsCanonicalizing([P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI, P::WORKFORCE_ASSIGN], $asks['open_task']);
        self::assertContains(P::WORKFORCE_REVIEW, $asks['review_work']);
    }

    #[Test]
    public function a_ceiling_that_reads_enough_and_may_not_do_it_is_short_and_says_so(): void
    {
        $short = $this->own('شمّاء', [P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI]);
        $whole = $this->own('مزنة', [P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI, P::WORKFORCE_ASSIGN]);

        self::assertContains('skills_read_beyond_its_ceiling', $this->thoughtsOf($short));
        self::assertNotContains('skills_read_beyond_its_ceiling', $this->thoughtsOf($whole));
    }

    #[Test]
    public function a_trial_that_was_refused_for_it_says_that_and_not_that_nothing_was_recorded(): void
    {
        self::assertSame('صلاحياته لا تشمل إسناد العمل إلى الموظفين.', AcademyAnswer::why('not_yours_to_give')['ar']);
        self::assertNotSame(AcademyAnswer::why('not_said')['en'], AcademyAnswer::why('say_what_is_to_be_done')['en']);
    }

    #[Test]
    public function what_a_skill_says_more_with_is_offered_beside_what_it_takes(): void
    {
        $told = $this->asks($this->writes, 'GET', 'studio/choices')->assertOk()->json('data');

        self::assertContains(P::FINANCE_VIEW_EXPENSES, $told['more_with']['financial_analysis']);
        self::assertSame([], array_intersect($told['more_with']['financial_analysis'], $told['asks']['financial_analysis']));
    }

    #[Test]
    public function what_was_refused_may_be_written_anew_and_only_that(): void
    {
        $one = $this->toReview($this->made(['role' => 'financial_analyst', 'name_en' => 'Dana']));
        $may = fn (): array => $this->asks($this->writes, 'GET', 'versions/'.$this->last($one)->id.'/builder')->assertOk()->json('data.version.may');
        self::assertNotContains('next_version', $may());

        $version = $this->last($one);
        self::assertSame([], $this->inOffice($this->oursOffice, $this->owner, fn (): array => app(StaffDesk::class)->moveVersion($version, WorkforceDeploymentVersion::REFUSED, $this->owner, $one->refresh(), 'It says too little')));
        self::assertContains('next_version', $may());
        $all = $this->asks($this->writes, 'GET', 'deployments/'.$one->id.'/versions')->assertOk()->json('data');
        self::assertContains('next_version', $all[0]['may']);
    }

    /** @param  list<string>  $rights */
    private function own(string $name, array $rights): WorkforceDeployment
    {
        return $this->made(['name_ar' => $name, 'title_ar' => 'متابعة الفروع', 'terms' => ['skills' => ['open_task'], 'permissions' => $rights, 'level' => 3]]);
    }

    /** @return list<string> */
    private function thoughtsOf(WorkforceDeployment $employee): array
    {
        $version = $this->pastTheDoors(fn () => WorkforceDeploymentVersion::query()->where('deployment_id', $employee->id)->latest('id')->firstOrFail());
        $told = $this->inOffice($this->oursOffice, $this->writes, fn (): array => app(Builder::class)->of($version, $this->oursOffice, $this->writes));

        return array_values(array_merge(...array_map(static fn (array $step): array => array_column($step['thoughts'] ?? [], 'code') ?: array_column($step['thoughts'] ?? [], 'key'), $told['steps'])));
    }
}
