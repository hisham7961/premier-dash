<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Contracts\Seats as SeatsContract;
use App\Domain\Workforce\Office\Catalogue;
use App\Domain\Workforce\Office\LayoutRules;
use App\Domain\Workforce\Office\Settlement;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Domain\Workforce\Staff\PeopleDesk;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceEvent;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use App\Models\WorkforceSeat;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The house follows the registry: who begins finds a desk, who goes frees it, and nothing of it stops anybody's work. */
final class OfficeHouseTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private User $chair;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW]);
        $this->skillsAreThere();
        $this->testsSay(true);
        $this->chair = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_STAFF, P::WORKFORCE_ADMINISTER], [$this->books['ours']->id]);
    }

    #[Test]
    public function an_office_has_its_house_before_anybody_works_in_it(): void
    {
        foreach ([$this->oursOffice, $this->plannedOffice, $this->groupOffice] as $office) {
            $version = $this->pastTheDoors(static fn () => WorkforceLayout::query()->where('office_id', $office->id)->sole());
            $this->assertSame([1, WorkforceLayout::CURRENT, 'office_opened', null], [$version->number, $version->state, $version->why, $version->made_by]);
            $this->assertSame([], LayoutRules::problems($version->body));
            $this->assertContains('reception', array_column($version->body['floors'][0]['rooms'], 'kind'));
        }
    }

    #[Test]
    public function whoever_begins_gets_a_desk_in_their_department_and_the_event_says_why(): void
    {
        $finance = $this->department('finance');
        $first = $this->atWork($finance);
        $second = $this->atWork($finance);
        $this->colleague($this->insider, $finance);

        $seats = $this->seats();
        $this->assertEqualsCanonicalizing(['d'.$first->id, 'd'.$second->id, 'u'.$this->person($this->insider)->id], array_keys($seats));
        $this->assertCount(1, array_unique(array_column($seats, 'room')));
        $this->assertCount(3, array_unique(array_column($seats, 'seat')));
        $this->assertSame($finance->name_en, $this->room($seats['d'.$first->id]['room'])['label']);

        $told = $this->pastTheDoors(static fn () => WorkforceEvent::query()->where('type', 'seat.changed')->where('deployment_id', $first->id)->get());
        $this->assertCount(1, $told);
        $this->assertSame([$seats['d'.$first->id]['seat'], 'deployment_active'], [$told[0]->facts['seat'], $told[0]->facts['why']]);

        // Run again it changes and says nothing.
        $before = $this->pastTheDoors(static fn (): array => [WorkforceEvent::query()->count(), WorkforceLayout::query()->count()]);
        $this->pastTheDoors(fn () => app(SeatsContract::class)->settle($this->oursOffice, 'made_up'));
        $this->assertSame($before, $this->pastTheDoors(static fn (): array => [WorkforceEvent::query()->count(), WorkforceLayout::query()->count()]));
    }

    #[Test]
    public function the_room_of_the_direction_and_the_one_of_its_leaders_have_names_of_their_own(): void
    {
        $direction = $this->department('direction');
        $chief = $this->atWork($direction, ['template_key' => 'chief_of_staff']);
        $this->atWork($direction);

        $names = array_column(array_filter(array_merge(...array_column($this->house()['layout']['floors'], 'rooms')), static fn (array $one): bool => ($one['department'] ?? null) === $direction->id), 'label');
        $this->assertCount(2, $names);
        $this->assertCount(2, array_unique($names));
        $this->assertSame('Executive management', $this->room($this->seats()['d'.$chief->id]['room'])['label']);
    }

    #[Test]
    public function a_pause_keeps_the_desk_and_whoever_comes_back_finds_the_one_they_had(): void
    {
        $finance = $this->department('finance');
        $first = $this->atWork($finance);
        $this->atWork($finance);
        $desk = $this->seats()['d'.$first->id]['seat'];

        $this->move($first, D::SUSPENDED);
        $this->assertSame($desk, $this->seats()['d'.$first->id]['seat']);

        $this->move($first, D::RETIRED);
        $this->assertArrayNotHasKey('d'.$first->id, $this->seats());
        $this->assertSame($desk, $this->pastTheDoors(static fn () => WorkforceSeat::query()->where('deployment_id', $first->id)->sole())->seat);

        $this->pastTheDoors(static fn () => $first->forceFill(['state' => D::ACTIVE])->save());
        $this->pastTheDoors(fn () => app(SeatsContract::class)->settle($this->oursOffice, 'made_up'));
        $this->assertSame($desk, $this->seats()['d'.$first->id]['seat']);
    }

    #[Test]
    public function a_failing_planner_stops_no_activation_and_the_next_reader_makes_it_up(): void
    {
        $finance = $this->department('finance');
        DB::statement('alter table workforce_seats rename column room to not_there');
        $one = $this->atWork($finance);
        $this->assertSame(D::ACTIVE, $this->pastTheDoors(static fn () => $one->refresh())->state);
        DB::statement('alter table workforce_seats rename column not_there to room');

        $this->assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceSeat::query()->count()));
        $this->assertArrayHasKey('d'.$one->id, $this->seats());

        // And the command of the minute does, where nobody looks.
        $this->pastTheDoors(static fn () => WorkforceSeat::query()->update(['left_at' => now()]));
        Cache::flush();
        $this->artisan('premier:workforce-desks')->assertSuccessful();
        $this->assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceSeat::query()->whereNull('left_at')->count()));
    }

    #[Test]
    public function what_somebody_became_while_the_house_could_not_follow_is_made_up_too(): void
    {
        $finance = $this->department('finance');
        $one = $this->atWork($finance);
        $this->atWork($finance);
        $this->atWork($finance);
        $sits = fn (): array => $this->pastTheDoors(static fn (): array => WorkforceSeat::query()->where('deployment_id', $one->id)->sole()->only(['room', 'sits_as']));
        $before = $sits();

        DB::statement('alter table workforce_seats rename column room to not_there');
        $this->assertSame([], $this->in(fn (): array => app(DepartmentDesk::class)->change($finance->refresh(), ['lead_deployment_id' => $one->id], $this->owner)));
        DB::statement('alter table workforce_seats rename column not_there to room');
        $this->assertSame((int) $one->id, (int) $this->pastTheDoors(static fn () => $finance->refresh())->lead_deployment_id);
        $this->assertSame($before, $sits());

        Cache::flush();
        $this->artisan('premier:workforce-desks')->assertSuccessful();
        $this->assertSame('leads', $sits()['sits_as']);
        $this->assertNotSame($before['room'], $sits()['room']);
        // Once it has followed, nothing is left to make up.
        $this->assertFalse($this->pastTheDoors(fn (): bool => app(Settlement::class)->isBehind($this->oursOffice)));
    }

    #[Test]
    public function somebody_at_a_desk_that_is_not_in_the_house_is_given_one(): void
    {
        $one = $this->atWork($this->department('finance'));
        $this->pastTheDoors(static fn () => WorkforceSeat::query()->where('deployment_id', $one->id)->update(['seat' => 'r3.n9:1']));

        $this->assertTrue($this->pastTheDoors(fn (): bool => app(Settlement::class)->isBehind($this->oursOffice)));
        $this->assertNotSame('r3.n9:1', $this->seats()['d'.$one->id]['seat']);
        $this->assertFalse($this->pastTheDoors(fn (): bool => app(Settlement::class)->isBehind($this->oursOffice)));
    }

    #[Test]
    public function a_renamed_department_is_renamed_on_its_door_and_a_closed_one_leaves_its_room_for_a_while(): void
    {
        $finance = $this->department('finance');
        $data = $this->department('data');
        $one = $this->atWork($finance);
        $room = $this->seats()['d'.$one->id]['room'];
        $numbers = fn (): array => $this->pastTheDoors(static fn (): array => WorkforceLayout::query()->orderBy('id')->pluck('number')->all());
        $before = $numbers();

        $desk = app(DepartmentDesk::class);
        $this->assertSame([], $this->in(fn () => $desk->change($finance, ['name_en' => 'Money', 'name_ar' => 'المال'], $this->chair)));
        $this->assertSame(['Money', 'المال'], [$this->room($room)['label'], $this->room($room)['label_ar']]);
        $this->assertSame($before, $numbers(), 'A name is no version of the house.');

        $this->assertSame([], $this->in(fn () => $desk->close($finance->refresh(), $data, $this->chair)));
        $this->assertSame($data->id, $this->pastTheDoors(static fn () => $one->refresh())->department_id);
        $this->assertSame([], LayoutRules::problems($this->house()['layout']));
        $this->assertSame($data->name_en, $this->room($this->seats()['d'.$one->id]['room'])['label']);

        $this->travel(40)->days();
        Cache::flush();
        $this->assertSame([], array_filter($this->house()['version']->empty), 'A room that stood empty for thirty days is given back.');
        $this->assertArrayHasKey('d'.$one->id, $this->seats());
    }

    #[Test]
    public function a_colleague_has_a_desk_on_the_days_they_work_there(): void
    {
        $finance = $this->department('finance');
        $person = $this->colleague($this->insider, $finance, ['from_on' => now()->addDays(5)->toDateString(), 'until_on' => now()->addDays(9)->toDateString()]);
        $this->assertSame([], $this->seats());

        foreach ([6 => ['u'.$person->id], 6 + 5 => []] as $days => $there) {
            $this->travelTo(now()->startOfDay()->addDays($days === 6 ? 6 : 5)->addHours(12));
            Cache::flush();
            $this->artisan('premier:workforce-desks');
            $this->assertSame($there, array_keys($this->seats()));
        }
    }

    #[Test]
    public function a_shared_employee_has_a_desk_in_each_office_and_neither_tells_of_the_other(): void
    {
        $shared = $this->pastTheDoors(fn () => WorkforceEmployee::query()->create(['kind' => WorkforceEmployee::SHARED, 'name_en' => 'Omar', 'name_ar' => 'عمر', 'title_en' => 'Counsel', 'title_ar' => 'مستشار', 'look' => ['cast' => 'm02', 'cloth' => 'navy', 'accent' => 'white'], 'created_by' => $this->owner->id]));
        $here = $this->employ($this->oursOffice, employee: $shared);
        $there = $this->employ($this->theirsOffice, employee: $shared);

        foreach ([[$this->oursOffice, $here], [$this->theirsOffice, $there]] as [$office, $one]) {
            $house = $this->house($office);
            $this->assertSame([$one->id], array_column($house['seats'], 'deployment'));
            $this->assertSame('o'.$office->id, $house['layout']['id']);
        }
    }

    #[Test]
    public function two_alike_do_not_sit_beside_each_other_and_what_was_chosen_stays(): void
    {
        $finance = $this->department('finance');
        $looks = [];

        for ($i = 0; $i < 4; $i++) {
            $one = $this->atWork($finance, ['template_key' => 'financial_analyst']);
            $looks[] = $this->pastTheDoors(static fn () => $one->employee()->first())->look;
        }

        $cast = Catalogue::cast()['cast'];
        $this->assertCount(4, array_unique(array_column($looks, 'cast')));
        $this->assertCount(1, array_unique(array_map(static fn (array $one): string => $cast[$one['cast']]['shape'], $looks)));

        $chosen = ['cast' => $looks[0]['cast'], 'cloth' => 'burgundy', 'accent' => 'rose'];
        $one = $this->atWork($finance, ['template_key' => 'financial_analyst', 'look' => $chosen]);
        $this->assertEquals($chosen, $this->pastTheDoors(static fn () => $one->employee()->first())->look);
    }

    private function department(string $key): WorkforceDepartment
    {
        $this->in(fn (): array => app(DepartmentDesk::class)->open($this->oursOffice, [$key], $this->chair));

        return $this->pastTheDoors(fn () => WorkforceDepartment::query()->where('office_id', $this->oursOffice->id)->where('key', $key)->sole());
    }

    /** @param  array<string, mixed>  $as */
    private function atWork(WorkforceDepartment $department, array $as = []): D
    {
        $look = $as['template_key'] ?? null;
        static $n = 0;
        $as += ['name_en' => 'Invented '.(++$n), 'name_ar' => 'مخترع '.$n];

        if ($look !== null) {
            $as += ['template_version' => TemplateCatalogue::get($look)->version, 'look' => TemplateCatalogue::get($look)->look];
        }

        $one = $this->employ($this->oursOffice, as: $as, state: D::APPROVED);
        $this->pastTheDoors(static fn () => $one->version()->update(['effective_at' => null]));
        $this->pastTheDoors(static fn () => $one->forceFill(['department_id' => $department->id])->save());
        $this->move($one, D::ACTIVE);

        return $one;
    }

    private function move(D $one, string $to): void
    {
        $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->move($one->refresh(), $to, $this->chair, 'Invented')));
    }

    /** @param  array<string, mixed>  $with */
    private function colleague(User $user, WorkforceDepartment $department, array $with = []): WorkforcePerson
    {
        [$person, $problems] = $this->in(fn (): array => app(PeopleDesk::class)->takeIn($this->oursOffice, (int) $user->id, ['department_id' => $department->id] + $with, $this->chair));
        $this->assertSame([], $problems);

        return $person;
    }

    private function person(User $user): WorkforcePerson
    {
        return $this->pastTheDoors(fn () => WorkforcePerson::query()->where('office_id', $this->oursOffice->id)->where('user_id', $user->id)->sole());
    }

    /** @return array<string, array<string, mixed>> who sits where, after somebody looked */
    private function seats(): array
    {
        $seats = $this->house()['seats'];

        return array_combine(array_map(static fn (array $one): string => $one['deployment'] === null ? 'u'.$one['person'] : 'd'.$one['deployment'], $seats), $seats);
    }

    /** @return array<string, mixed> */
    private function room(string $id): array
    {
        return array_find(array_merge(...array_column($this->house()['layout']['floors'], 'rooms')), static fn (array $one): bool => $one['id'] === $id);
    }

    /** @return array<string, mixed> */
    private function house(?WorkforceOffice $office = null): array
    {
        return $this->pastTheDoors(fn (): array => app(SeatsContract::class)->of($office ?? $this->oursOffice));
    }

    private function in(Closure $work): mixed
    {
        return $this->inOffice($this->oursOffice, $this->chair, $work);
    }
}
