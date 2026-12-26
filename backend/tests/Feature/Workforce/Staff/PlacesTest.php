<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Who stands where, who manages and who reviews: no circle, nobody over their own work, and no right by a title. */
final class PlacesTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private D $one;

    private D $two;

    private D $three;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_REVIEW]);
        $this->skillsAreThere();
        $this->one = $this->employ($this->oursOffice);
        $this->two = $this->employ($this->oursOffice, as: ['name_en' => 'Salma', 'name_ar' => 'سلمى']);
        $this->three = $this->employ($this->oursOffice, as: ['name_en' => 'Mansour', 'name_ar' => 'منصور']);
        // Whoever is at work has a department and a reviewer; what is tried below is only what is named there.
        $this->pastTheDoors(function (): void {
            $department = WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية']);
            D::query()->whereKey([$this->one->id, $this->two->id, $this->three->id])->update(['department_id' => $department->id, 'reviewer_user_id' => $this->insider->id]);
        });
    }

    #[Test]
    public function nobody_ends_up_over_themselves_and_nobody_reviews_their_own_work(): void
    {
        $this->assertSame([], $this->stands($this->two, ['manager_deployment_id' => $this->one->id]));
        $this->assertSame([], $this->stands($this->three, ['manager_deployment_id' => $this->two->id]));

        // One under three, who is under two, who is under one.
        $this->assertSame(['managers_go_round_in_a_circle'], $this->stands($this->one, ['manager_deployment_id' => $this->three->id]));
        $this->assertSame(['managers_go_round_in_a_circle'], $this->stands($this->one, ['manager_deployment_id' => $this->one->id]));
        $this->assertSame(['nobody_reviews_themselves'], $this->stands($this->one, ['reviewer_deployment_id' => $this->one->id]));
        $this->assertSame(['reviewer_works_for_it'], $this->stands($this->one, ['reviewer_deployment_id' => $this->three->id]));
        $this->assertSame(['reviewer_is_the_manager'], $this->stands($this->three, ['reviewer_deployment_id' => $this->two->id]));
        $this->assertSame([], $this->stands($this->three, ['reviewer_deployment_id' => $this->one->id]));
        $this->assertSame(['one_manager'], $this->stands($this->two, ['manager_user_id' => $this->owner->id, 'manager_deployment_id' => $this->one->id]));
    }

    #[Test]
    public function two_do_not_review_each_other_and_whoever_reviews_somebody_does_not_work_for_them(): void
    {
        $this->assertSame([], $this->stands($this->one, ['reviewer_deployment_id' => $this->two->id]));

        $this->assertSame(['they_review_each_other'], $this->stands($this->two, ['reviewer_deployment_id' => $this->one->id]));
        $this->assertSame(['it_reviews_its_manager'], $this->stands($this->two, ['manager_deployment_id' => $this->one->id]));
    }

    #[Test]
    public function nobody_from_outside_the_office_is_named_whether_a_person_or_an_employee(): void
    {
        $elsewhere = $this->employ($this->theirsOffice);

        foreach (['manager_deployment_id', 'reviewer_deployment_id'] as $line) {
            $this->assertSame(['employee_is_not_here'], $this->stands($this->one, [$line => $elsewhere->id]));
        }

        foreach (['manager_user_id', 'reviewer_user_id', 'responsible_user_id'] as $line) {
            $this->assertSame(['person_is_not_here'], $this->stands($this->one, [$line => $this->stranger->id]));
            $this->assertSame(['person_is_not_here'], $this->stands($this->one, [$line => $this->adviser->id]));
        }

        $this->assertSame(['reviewer_may_not_review'], $this->stands($this->one, ['reviewer_user_id' => $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id])->id]));
    }

    #[Test]
    public function to_stand_over_somebody_gives_a_person_no_right(): void
    {
        $colleague = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_REVIEW], [$this->books['ours']->id]);
        $this->assertSame([], $this->stands($this->one, ['manager_user_id' => $colleague->id, 'responsible_user_id' => $colleague->id]));

        $this->assertFalse(OfficesInReach::holdsFor($colleague, P::WORKFORCE_STAFF, $this->oursOffice));
        $this->assertSame(['not_permitted'], $this->stands($this->one, ['reviewer_user_id' => $this->owner->id], $colleague));
        $this->assertSame(['not_permitted'], $this->inOffice($this->oursOffice, $colleague, fn (): array => app(StaffDesk::class)->move($this->one->refresh(), D::SUSPENDED, $colleague, 'Invented')));
    }

    #[Test]
    public function what_a_move_changes_is_told_by_name_before_it_is_made(): void
    {
        $told = $this->inOffice($this->oursOffice, $this->insider, fn () => app(StaffDesk::class)->wouldChange($this->one, 'place', ['manager_deployment_id' => $this->two->id], $this->insider));

        $this->assertSame([], $told->problems);
        $this->assertContains(['what' => 'manager', 'from' => null, 'to' => 'employee:'.$this->two->id], $told->changes);
        $this->assertNull($this->one->refresh()->manager_deployment_id);
    }

    #[Test]
    public function a_shared_employee_has_one_name_and_shows_in_an_office_nothing_of_another(): void
    {
        $draft = fn (WorkforceOffice $office, User $by, ?int $shared = null): array => $this->inOffice($office, $by, fn (): array => app(StaffDesk::class)->draft($office, new EmployeeDraft('tax_monitor', WorkforceEmployee::SHARED, shared: $shared), $by));
        [$here, $problems] = $draft($this->oursOffice, $this->insider);
        $this->assertSame([], $problems);

        // Whoever does not reach the office it came from does not know of it.
        $this->assertFalse($this->pastTheDoors(fn (): bool => app(StaffDesk::class)->pool($this->stranger)->whereKey($here->employee_id)->exists()));
        $this->assertSame(['shared_employee_is_not_there'], $draft($this->theirsOffice, $this->stranger, (int) $here->employee_id)[1]);
        // Where nobody said a role or a name, that is still all there is to say of somebody who is not there.
        $this->assertSame(['shared_employee_is_not_there'], $this->inOffice($this->theirsOffice, $this->stranger, fn (): array => app(StaffDesk::class)
            ->draft($this->theirsOffice, new EmployeeDraft(null, WorkforceEmployee::SHARED, shared: (int) $here->employee_id), $this->stranger))[1]);

        [$there, $problems] = $draft($this->twoBooksOffice, $this->insider, (int) $here->employee_id);
        $this->assertSame([], $problems);
        $this->assertSame([$here->employee_id, true], [$there->employee_id, $there->id !== $here->id]);
        $this->assertSame(['is_here_already'], $draft($this->twoBooksOffice, $this->insider, (int) $here->employee_id)[1]);

        // Each deployment, version and event is that of its own office.
        $this->inOffice($this->twoBooksOffice, $this->insider, function () use ($here, $there): void {
            $this->assertNull(D::query()->find($here->id));
            $this->assertSame([$there->id], D::query()->where('employee_id', $here->employee_id)->pluck('id')->all());
            $this->assertSame([$there->id], WorkforceEvent::query()->whereNotNull('deployment_id')->distinct()->pluck('deployment_id')->all());
            $this->assertCount(1, WorkforceEmployee::query()->findOrFail($here->employee_id)->deployments()->get());
        });
    }

    #[Test]
    public function an_assistant_works_for_one_person_and_takes_the_name_of_nobody(): void
    {
        $assistant = fn (?int $for, array $words = []): array => $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(StaffDesk::class)->draft($this->oursOffice, new EmployeeDraft('personal_assistant', WorkforceEmployee::PERSONAL, words: $words, forUser: $for), $this->insider));

        $this->assertSame(['say_whose_assistant'], $assistant(null)[1]);
        $this->assertSame(['person_is_not_here'], $assistant((int) $this->stranger->id)[1]);
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $this->insider->id, 'part' => 'member']));
        $this->assertContains('name_of_a_colleague', $assistant((int) $this->insider->id, ['name_en' => $this->insider->name])[1]);
        $this->assertSame([], $assistant((int) $this->insider->id)[1]);
        $this->assertSame(['has_an_assistant_already'], $assistant((int) $this->insider->id, ['name_en' => 'Rana', 'name_ar' => 'رنا'])[1]);
    }

    /** @return list<string> */
    private function stands(D $who, array $place, ?User $by = null): array
    {
        $by ??= $this->insider;

        return $this->inOffice($this->oursOffice, $by, fn (): array => app(StaffDesk::class)->place($who->refresh(), $place, $by));
    }
}
