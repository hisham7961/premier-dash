<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceEmployee as E;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Whose word counts for an employee: in each of its offices, over words of one's own, after a suspension, and once its days are over. */
final class WhoDecidesTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** Prepares and appoints in our office alone. */
    private User $both;

    private User $studio;

    private User $chair;

    private User $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_REVIEW]);
        $books = [$this->books['ours']->id];
        $this->both = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], $books);
        $this->studio = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF], $books);
        $this->chair = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], $books);
        $this->guard = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STOP], $books);
        $this->skillsAreThere();
        $this->testsSay(true);
    }

    #[Test]
    public function a_shared_employee_is_renamed_by_its_maker_where_they_may_in_every_office_it_stands_in(): void
    {
        $here = $this->drafted($this->both, kind: E::SHARED);
        $employee = $this->pastTheDoors(static fn (): E => E::query()->findOrFail($here->employee_id));
        $there = $this->employ($this->twoBooksOffice, employee: $employee);

        // They reach our office alone, and are told nothing of the other one but that there is one.
        $this->assertSame(['shared_employee_stands_elsewhere'], $this->rename($here, $this->both, 'Rana'));
        $this->assertSame([$employee->name_en, 1], $this->pastTheDoors(static fn (): array => [$employee->refresh()->name_en, $there->refresh()->lock_version]));

        // Whoever reaches both and made it gives it a name that is free in both.
        $this->pastTheDoors(fn () => $employee->forceFill(['created_by' => $this->insider->id])->save());
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->twoBooksOffice->id, 'user_id' => $this->owner->id, 'part' => 'member']));
        $this->assertSame(['name_of_a_colleague'], $this->rename($here, $this->insider, $this->owner->name));
        $this->assertSame([], $this->rename($here, $this->insider, 'Rana'));
        $this->assertSame(['Rana', 2], $this->pastTheDoors(static fn (): array => [$employee->refresh()->name_en, $there->refresh()->lock_version]));
        $this->assertEqualsCanonicalizing([(int) $this->oursOffice->id, (int) $this->twoBooksOffice->id], AuditLog::query()->withoutGlobalScopes()->where('action', 'workforce.employee.renamed')->get()->map(static fn (AuditLog $one): int => (int) $one->context['workforce_office_id'])->unique()->values()->all());
    }

    #[Test]
    public function what_a_retired_employee_was_called_stays(): void
    {
        $one = $this->drafted($this->studio);
        $this->assertSame([], $this->act($one, D::RETIRED, $this->studio, 'Invented'));

        $this->assertSame(['employee_is_retired'], $this->rename($one, $this->studio, 'Rana'));
        $this->assertNotContains('rename', $this->in(fn (): array => app(StaffDesk::class)->may($one->refresh(), $this->oursOffice, $this->studio)));
    }

    #[Test]
    public function whoever_wrote_words_that_nobody_approved_does_not_approve_them_in_a_later_version(): void
    {
        $refused = $this->drafted($this->both, ['instructions' => 'Look twice at the margin']);
        $this->act($refused, D::TESTING, $this->both);
        $this->act($refused, D::IN_REVIEW, $this->both);
        $this->assertSame([], $this->act($refused, D::DRAFT, $this->chair, 'Too much'));
        $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->newVersion($refused->refresh(), [], $this->studio))[1]);

        $back = $this->drafted($this->both, ['instructions' => 'Look twice at the tax'], ['name_en' => 'Rana', 'name_ar' => 'رنا']);
        $this->act($back, D::TESTING, $this->both);
        $this->act($back, D::RETIRED, $this->both, 'Invented');
        $this->assertSame([], $this->act($back, D::DRAFT, $this->studio));

        foreach ([$refused, $back] as $one) {
            $this->assertSame([], $this->act($one, D::TESTING, $this->studio));
            $this->assertSame([], $this->act($one, D::IN_REVIEW, $this->studio));
            $this->assertSame(['not_ones_own'], $this->approve($one, $this->both));
            $this->assertSame([], $this->approve($one, $this->chair));
        }

        // Words that were approved are nobody's own any more.
        $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->newVersion($refused->refresh(), ['tone' => 'brief'], $this->studio))[1]);
        $this->assertSame([(int) $this->studio->id], $this->in(fn (): array => $this->last($refused)->written_by));
    }

    #[Test]
    public function whoever_may_only_stop_puts_an_employee_back_to_what_it_was_and_to_nothing_more(): void
    {
        $one = $this->employ($this->oursOffice);
        $this->assertSame([], $this->act($one, D::LIMITED, $this->chair, 'It misjudged the tax'));
        $this->assertSame([], $this->act($one, D::SUSPENDED, $this->guard, 'A closer look'));

        $this->assertSame(['not_permitted'], $this->act($one, D::ACTIVE, $this->guard));
        $this->assertSame(['not_permitted'], $this->in(fn () => app(StaffDesk::class)->wouldChange($one->refresh(), 'move', ['to' => D::ACTIVE], $this->guard))->problems);
        $may = $this->in(fn (): array => app(StaffDesk::class)->may($one->refresh(), $this->oursOffice, $this->guard));
        $this->assertSame([D::LIMITED], $may);

        // Limited as before, for the reason it had.
        $this->assertSame([], $this->act($one, D::LIMITED, $this->guard));
        $this->assertSame([D::LIMITED, 'It misjudged the tax', null], [$one->refresh()->state, $one->state_reason, $one->suspended_from]);
        $this->act($one, D::SUSPENDED, $this->guard, 'A closer look');
        $this->assertSame([], $this->act($one, D::ACTIVE, $this->chair));
    }

    #[Test]
    public function a_version_approved_on_the_tests_of_an_earlier_one_rests_on_them_for_as_long_as_it_is_in_force(): void
    {
        $one = $this->drafted($this->studio);
        $first = $this->in(fn (): V => $this->last($one));
        $this->onlyThisWasTested((int) $first->id);
        $this->toWork($one);

        foreach (['brief', 'warm'] as $tone) {
            [$next, $problems] = $this->in(fn (): array => app(StaffDesk::class)->newVersion($one->refresh(), ['tone' => $tone], $this->studio));
            $this->assertSame([], $problems);

            foreach ([V::TESTING, V::IN_REVIEW] as $to) {
                $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->moveVersion($next->refresh(), $to, $this->studio, $one->refresh())), $tone.' '.$to);
            }

            $this->assertSame([], $this->approve($one, $this->chair));
            $this->assertSame((int) $first->id, $this->pastTheDoors(static fn (): int => (int) $next->refresh()->tested_as));
            $this->assertTrue($this->in(fn (): ?bool => app(StaffDesk::class)->trial($next->refresh())->passed));
            $this->assertSame([], $this->act($one, D::SUSPENDED, $this->guard, 'A closer look'));
            $this->assertSame([], $this->act($one, D::ACTIVE, $this->guard));
        }
    }

    #[Test]
    public function an_employee_meets_the_same_questions_in_an_office_whether_it_is_new_shared_or_brought_back(): void
    {
        $officer = array_find(TemplateCatalogue::all(), static fn (Template $one): bool => $one->officer === 'legal')->key;
        $elsewhere = $this->drafted($this->insider, [], ['name_en' => 'Hashem', 'name_ar' => 'هاشم'], $officer, E::SHARED, $this->twoBooksOffice);
        $namesake = $this->drafted($this->insider, [], ['name_en' => $this->insider->name], kind: E::SHARED, office: $this->twoBooksOffice);
        $this->drafted($this->insider, [], ['name_en' => 'Hashem', 'name_ar' => 'هاشم'], $officer);
        $this->pastTheDoors(fn () => WorkforcePerson::query()->create(['office_id' => $this->oursOffice->id, 'user_id' => $this->insider->id, 'part' => 'member']));
        $take = fn (D $one): array => $this->in(fn (): array => app(StaffDesk::class)->draft($this->oursOffice, new EmployeeDraft(null, E::SHARED, shared: (int) $one->employee_id), $this->insider))[1];

        $this->assertSame(['officer_is_here_already', 'name_is_taken'], $take($elsewhere));
        $this->assertSame(['name_of_a_colleague'], $take($namesake));

        $assistant = fn (string $name): array => $this->in(fn (): array => app(StaffDesk::class)->draft($this->oursOffice, new EmployeeDraft('personal_assistant', E::PERSONAL, words: ['name_en' => $name], forUser: (int) $this->chair->id), $this->studio));
        $first = $assistant('Rana')[0];
        $this->act($first, D::RETIRED, $this->studio, 'Invented');
        $this->assertSame([], $assistant('Dana')[1]);
        $this->assertSame(['has_an_assistant_already'], $this->act($first, D::DRAFT, $this->studio));
    }

    #[Test]
    public function an_employee_works_only_within_its_days_and_while_somebody_answers_for_it(): void
    {
        $late = $this->employ($this->oursOffice);
        $orphan = $this->employ($this->oursOffice, as: ['name_en' => 'Salma', 'name_ar' => 'سلمى']);
        $well = $this->employ($this->oursOffice, as: ['name_en' => 'Mansour', 'name_ar' => 'منصور']);
        $gone = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $place = fn (D $one, array $place): array => $this->in(fn (): array => app(StaffDesk::class)->place($one->refresh(), $place + ['department_id' => $this->finance($this->oursOffice), 'reviewer_user_id' => (int) $this->insider->id], $this->chair));
        $this->assertSame([], $place($late, ['until_on' => app(EntityClock::class)->today($this->ours)->toDateString()]));
        $this->assertSame([], $place($orphan, ['responsible_user_id' => (int) $gone->id]));
        $works = fn (): array => $this->pastTheDoors(static fn (): array => array_map(static fn (D $one): bool => D::query()->findOrFail($one->id)->isAtWork(), [$late, $orphan, $well]));
        $this->assertSame([true, true, true], $works());

        $gone->forceFill(['is_active' => false])->save();
        $this->travel(1)->days();
        $this->assertSame([false, false, true], $works());
        $told = $this->callAs($this->chair, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/deployments/{$orphan->id}")->assertOk();
        $told->assertJsonPath('data.responsible.reaches_the_office', false)->assertJsonPath('data.held_back.0.code', 'nobody_answers_for_it');

        $this->artisan('premier:workforce-staff')->assertSuccessful();
        $states = $this->pastTheDoors(static fn (): array => array_map(static fn (D $one): array => [$one->refresh()->state, $one->state_reason], [$late, $orphan, $well]));
        $this->assertSame([[D::SUSPENDED, 'its_time_is_over'], [D::SUSPENDED, 'nobody_answers_for_it'], [D::ACTIVE, null]], $states);
        $row = $this->callAs($this->chair, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/deployments/{$late->id}")->json('data');
        $this->assertSame('Its last day is over.', $row['state_reason']);
        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $row['state_reason_ar']);
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  array<string, string>  $words
     */
    private function drafted(User $by, array $terms = [], array $words = [], string $role = 'financial_analyst', string $kind = E::DEDICATED, ?WorkforceOffice $office = null): D
    {
        $office ??= $this->oursOffice;

        return $this->inOffice($office, $by, function () use ($office, $by, $terms, $words, $role, $kind): D {
            [$one, $problems] = app(StaffDesk::class)->draft($office, new EmployeeDraft($role, $kind, words: $words, place: [
                'department_id' => $this->finance($office), 'manager_user_id' => $this->owner->id, 'reviewer_user_id' => $this->insider->id, 'responsible_user_id' => $this->owner->id,
            ], terms: $terms), $by);
            $this->assertSame([], $problems);

            return $one;
        });
    }

    private function finance(WorkforceOffice $office): int
    {
        return (int) WorkforceDepartment::query()->firstOrCreate(['office_id' => $office->id, 'key' => 'finance'], ['name_en' => 'Finance', 'name_ar' => 'المالية'])->id;
    }

    private function toWork(D $one): void
    {
        $this->assertSame([], $this->act($one, D::TESTING, $this->studio));
        $this->assertSame([], $this->act($one, D::IN_REVIEW, $this->studio));
        $this->assertSame([], $this->approve($one, $this->chair));
        $this->assertSame([], $this->act($one, D::ACTIVE, $this->chair));
    }

    private function onlyThisWasTested(int $version): void
    {
        $this->app->instance(Trials::class, new readonly class($version) implements Trials
        {
            public function __construct(private int $tested) {}

            public function run(V $version, array $exercises, User $by): Trial
            {
                return $this->last($version);
            }

            public function last(V $version): Trial
            {
                return (int) $version->id === $this->tested ? new Trial(1, true, [], [], CarbonImmutable::now()) : Trial::never('never_made');
            }
        });
    }

    /** @return list<string> */
    private function rename(D $one, User $by, string $name): array
    {
        return $this->inOffice($this->oursOffice, $by, fn (): array => app(StaffDesk::class)->rename($one->refresh(), ['name_en' => $name, 'name_ar' => $name], null, $by));
    }

    private function last(D $one): V
    {
        return $one->versions()->firstOrFail();
    }

    /** @return list<string> */
    private function act(D $one, string $to, ?User $by, ?string $why = null): array
    {
        return $this->in(fn (): array => app(StaffDesk::class)->move($one->refresh(), $to, $by, $why));
    }

    /** @return list<string> */
    private function approve(D $one, User $by): array
    {
        return $this->in(fn (): array => app(StaffDesk::class)->moveVersion($this->last($one), V::APPROVED, $by, $one->refresh(), null, ['seen' => $this->last($one)->digest]));
    }

    private function in(\Closure $work): mixed
    {
        return $this->inOffice($this->oursOffice, $this->owner, $work);
    }
}
