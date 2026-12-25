<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Domain\Workforce\Staff\PeopleDesk;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Departments that are closed without losing who was there, and colleagues who hand over before they go. */
final class DepartmentsAndPeopleTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_REVIEW]);
        $this->colleague = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_REVIEW], [$this->books['ours']->id]);
    }

    #[Test]
    public function departments_are_opened_once_and_a_closed_one_keeps_whoever_left_before(): void
    {
        $this->assertSame([], $this->in(fn (): array => $this->departments()->open($this->oursOffice, ['finance', 'audit', 'law'], $this->insider)));
        $this->assertSame([], $this->in(fn (): array => $this->departments()->open($this->oursOffice, ['finance'], $this->insider)));
        $this->assertSame(['department_not_known'], $this->in(fn (): array => $this->departments()->open($this->oursOffice, ['magic'], $this->insider)));
        [$finance, $audit, $law] = [$this->department('finance'), $this->department('audit'), $this->department('law')];

        $gone = $this->employ($this->oursOffice, state: D::RETIRED);
        $here = $this->employ($this->oursOffice, as: ['name_en' => 'Salma', 'name_ar' => 'سلمى']);
        $this->pastTheDoors(static fn () => D::query()->whereKey([$gone->id, $here->id])->update(['department_id' => $finance->id]));

        $this->assertSame([], $this->in(fn (): array => $this->departments()->change($finance, ['parent_id' => $audit->id, 'lead_deployment_id' => $here->id], $this->insider)));
        $this->assertSame(['departments_go_round_in_a_circle'], $this->in(fn (): array => $this->departments()->change($audit, ['parent_id' => $finance->id], $this->insider)));
        $this->assertSame(['lead_is_not_in_the_department'], $this->in(fn (): array => $this->departments()->change($law, ['lead_deployment_id' => $here->id], $this->insider)));
        $this->assertSame(['name_is_taken'], $this->in(fn (): array => $this->departments()->change($law, ['name_en' => $finance->name_en], $this->insider)));

        $this->assertSame(['say_where_they_go'], $this->in(fn (): array => $this->departments()->close($finance, null, $this->insider)));
        // Into the department of law somebody at work is taken by who governs, while nobody is named for it.
        $this->assertSame(['approved_by_who_governs_or_is_named'], $this->in(fn (): array => $this->departments()->close($finance, $law, $this->insider)));
        $governs = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE, P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], [$this->books['ours']->id]);
        $this->assertSame([], $this->in(fn (): array => $this->departments()->close($finance, $law, $governs)));
        $this->assertSame([$law->id, $finance->id], [(int) $here->refresh()->department_id, (int) $gone->refresh()->department_id]);
        $this->assertNotNull($this->department('finance')->archived_at);

        $this->assertSame([], $this->in(fn (): array => $this->departments()->reopen($finance, $this->insider)));
        $this->assertNull($this->department('finance')->archived_at);
        $this->assertSame(['not_permitted'], $this->in(fn (): array => $this->departments()->open($this->oursOffice, ['data'], $this->colleague)));
    }

    #[Test]
    public function a_colleague_is_somebody_who_reaches_the_office_and_becomes_nothing_more_by_a_title(): void
    {
        $this->assertSame(['person_is_not_here'], $this->in(fn (): array => $this->people()->takeIn($this->oursOffice, (int) $this->stranger->id, [], $this->insider))[1]);
        $person = $this->takenIn($this->colleague, ['part' => 'manager', 'title_en' => 'Head of everything']);
        $this->assertSame(['is_a_colleague_already'], $this->in(fn (): array => $this->people()->takeIn($this->oursOffice, (int) $this->colleague->id, [], $this->insider))[1]);

        // The title and the part open nothing.
        $this->assertSame(['not_permitted'], $this->in(fn (): array => $this->people()->change($person, ['part' => 'member'], $this->colleague)));
        $this->assertSame(['part_not_known'], $this->in(fn (): array => $this->people()->change($person, ['part' => 'king'], $this->insider)));

        $boss = $this->takenIn($this->insider);
        $this->assertSame([], $this->in(fn (): array => $this->people()->change($person, ['manager_user_id' => $this->insider->id], $this->insider)));
        $this->assertSame(['managers_go_round_in_a_circle'], $this->in(fn (): array => $this->people()->change($boss, ['manager_user_id' => $this->colleague->id], $this->insider)));
    }

    #[Test]
    public function how_somebody_stands_is_said_by_themselves_and_is_not_known_until_they_did(): void
    {
        $person = $this->takenIn($this->colleague);
        $this->assertNull($person->standsAs());

        $this->assertSame(['only_they_say_how_they_stand'], $this->in(fn (): array => $this->people()->stand($person, 'away', null, $this->owner)));
        $this->assertSame(['standing_not_known'], $this->in(fn (): array => $this->people()->stand($person, 'lazy', null, $this->colleague)));
        $this->assertSame([], $this->in(fn (): array => $this->people()->stand($person, 'away', CarbonImmutable::now()->addHour(), $this->colleague)));
        $this->assertSame('away', $person->standsAs());

        $this->travel(2)->hours();
        $this->assertNotSame('away', $this->pastTheDoors(static fn (): ?string => $person->refresh()->standsAs()));
        $this->assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceEvent::query()->where('type', 'person.standing')->count()));
    }

    #[Test]
    public function nobody_goes_with_open_work_and_everything_else_goes_to_somebody_who_is_named(): void
    {
        $person = $this->takenIn($this->colleague);
        $employee = $this->employ($this->oursOffice);
        $this->pastTheDoors(fn () => $employee->forceFill(['responsible_user_id' => $this->colleague->id, 'reviewer_user_id' => $this->colleague->id])->save());
        $order = $this->order($this->oursOffice, $employee, ['stage' => Stage::Running->value], $this->colleague);
        $leave = fn (?User $to): array => $this->in(fn (): array => $this->people()->leave($person, $to, $this->insider));

        $this->assertEqualsCanonicalizing(['work_is_open_on_their_name', 'somebody_has_to_take_over'], $leave(null));
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update(['stage' => Stage::Cancelled->value, 'stage_reason' => 'Invented']));
        $this->assertSame(['somebody_has_to_take_over'], $leave(null));
        // Whoever takes over has to be able to: this one may not review.
        $this->assertSame(['successor_cannot_take_over'], $leave($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id])));
        $this->assertSame((int) $this->colleague->id, (int) $employee->refresh()->responsible_user_id);

        $this->assertSame([], $leave($this->owner));
        $this->assertSame([(int) $this->owner->id, (int) $this->owner->id], [(int) $employee->refresh()->responsible_user_id, (int) $employee->reviewer_user_id]);
        // Whoever came today is here until the day is over.
        $this->travel(1)->days();
        $this->assertSame(['has_left'], $this->in(fn (): array => $this->people()->change($person, ['part' => 'expert'], $this->insider)));

        // Back again, it is the same record.
        [$back, $problems] = $this->in(fn (): array => $this->people()->takeIn($this->oursOffice, (int) $this->colleague->id, [], $this->insider));
        $this->assertSame([[], $person->id, null], [$problems, $back->id, $back->until_on]);
    }

    private function takenIn(User $user, array $given = []): WorkforcePerson
    {
        [$person, $problems] = $this->in(fn (): array => $this->people()->takeIn($this->oursOffice, (int) $user->id, $given, $this->insider));
        $this->assertSame([], $problems);

        return $person;
    }

    private function department(string $key): WorkforceDepartment
    {
        return $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->where('office_id', $this->oursOffice->id)->where('key', $key)->firstOrFail());
    }

    private function departments(): DepartmentDesk
    {
        return app(DepartmentDesk::class);
    }

    private function people(): PeopleDesk
    {
        return app(PeopleDesk::class);
    }

    private function in(\Closure $work): mixed
    {
        return $this->inOffice($this->oursOffice, $this->insider, $work);
    }
}
