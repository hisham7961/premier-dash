<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\StaffMoves;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** An employee from its draft to its last day: every move there is, by whom, and nothing else. */
final class StaffMovesTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private User $studio;

    private User $chair;

    private User $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_REVIEW]);
        $books = [$this->books['ours']->id];
        $this->studio = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF], $books);
        $this->chair = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], $books);
        $this->guard = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STOP], $books);
        $this->skillsAreThere();
        $this->testsSay(true);
    }

    #[Test]
    public function an_employee_begins_only_after_tests_and_an_approval_by_somebody_who_did_not_write_it(): void
    {
        $one = $this->drafted();

        $this->assertSame(['no_such_move'], $this->act($one, D::ACTIVE, $this->chair));
        $this->assertSame([], $this->act($one, D::TESTING, $this->studio));
        // From here on its terms are what was handed in.
        $this->assertSame(['version_left_the_draft'], $this->in(fn (): array => app(StaffDesk::class)->write($this->last($one), ['tone' => 'brief'], $this->studio, $one->refresh())));

        $this->testsSay(null);
        $this->assertSame(['not_tested'], $this->act($one, D::IN_REVIEW, $this->studio));
        $this->testsSay(false);
        $this->assertSame(['tests_not_passed'], $this->act($one, D::IN_REVIEW, $this->studio));
        $this->testsSay(true);
        $this->assertSame([], $this->act($one, D::IN_REVIEW, $this->studio));

        $version = $this->in(fn (): V => $this->last($one));
        $this->assertSame(['not_permitted'], $this->approve($one, $this->studio, $version->digest));
        $this->assertSame(['say_which_version'], $this->approve($one, $this->chair, null));
        $this->assertSame(['version_is_another'], $this->approve($one, $this->chair, str_repeat('0', 64)));
        $this->assertSame([], $this->approve($one, $this->chair, $version->digest));
        $this->assertSame([], $this->act($one, D::ACTIVE, $this->chair));

        $this->assertSame([D::ACTIVE, $version->id, $version->terms['level']], [$one->refresh()->state, $one->version_id, $one->level]);
        $this->assertSame((int) $this->chair->id, (int) $this->pastTheDoors(fn (): ?int => $version->refresh()->approved_by));
    }

    #[Test]
    public function whoever_wrote_in_a_version_does_not_approve_it_not_even_the_owner(): void
    {
        $one = $this->drafted($this->owner);
        // The second hand in it is the hand of the chair, who also holds the right to write.
        $second = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->write($this->last($one), ['tone' => 'brief'], $second, $one->refresh())));
        $this->act($one, D::TESTING, $this->owner);
        $this->act($one, D::IN_REVIEW, $this->owner);
        $digest = $this->in(fn (): string => $this->last($one)->digest);

        foreach ([$this->owner, $second] as $writer) {
            $this->assertSame(['not_ones_own'], $this->approve($one, $writer, $digest));
        }

        $this->assertSame([], $this->approve($one, $this->chair, $digest));
    }

    #[Test]
    public function whoever_passed_a_part_begins_with_limits_and_never_whole(): void
    {
        $this->testsSay(false, ['financial_analysis']);
        $one = $this->drafted();
        $this->act($one, D::TESTING, $this->studio);
        $this->assertSame([], $this->act($one, D::IN_REVIEW, $this->studio));
        $this->assertSame([], $this->approve($one, $this->chair, $this->in(fn (): string => $this->last($one)->digest)));

        $this->assertSame(['only_with_limits'], $this->act($one, D::ACTIVE, $this->chair));
        $this->assertSame([], $this->act($one, D::LIMITED, $this->chair, 'It reads statements, and forecasts nothing yet'));
    }

    #[Test]
    public function every_pair_of_states_that_is_not_in_the_closed_list_is_refused_for_everybody(): void
    {
        foreach (D::STATES as $from) {
            $one = $this->employ($this->oursOffice, state: $from);

            foreach (array_diff(D::STATES, StaffMoves::OF_AN_EMPLOYEE[$from], [$from]) as $to) {
                $this->assertSame(['no_such_move'], $this->act($one, $to, $this->owner, 'Invented'), "{$from} to {$to}");
            }

            $this->assertSame($from, $one->refresh()->state);
        }
    }

    #[Test]
    public function each_move_is_for_whoever_holds_its_permission_and_says_why_where_it_takes_something_away(): void
    {
        $one = $this->employ($this->oursOffice);

        $this->assertSame(['not_permitted'], $this->act($one, D::SUSPENDED, $this->studio, 'Invented'));
        $this->assertSame(['say_why'], $this->act($one, D::SUSPENDED, $this->guard, ' '));
        $this->assertSame([], $this->act($one, D::SUSPENDED, $this->guard, 'Something looks wrong'));
        $this->assertSame('Something looks wrong', $one->refresh()->state_reason);
        // Whoever may suspend may take it back, and nothing more.
        $this->assertSame([], $this->act($one, D::ACTIVE, $this->guard));
        $this->assertSame(['not_permitted'], $this->act($one, D::RETIRED, $this->guard, 'Invented'));
        $this->assertSame(['not_permitted'], $this->act($one, D::SUSPENDED, $this->stranger, 'Invented'));

        // The platform suspends, for a budget that is spent, and does nothing else.
        $this->assertSame([], $this->act($one, D::SUSPENDED, null, 'budget_spent'));
        $this->assertSame(['not_permitted'], $this->act($one, D::ACTIVE, null));
    }

    #[Test]
    public function whoever_goes_leaves_no_open_work_and_nobody_without_a_reviewer(): void
    {
        $one = $this->employ($this->oursOffice);
        $other = $this->employ($this->oursOffice, as: ['name_en' => 'Salma', 'name_ar' => 'سلمى']);
        $third = $this->employ($this->oursOffice, as: ['name_en' => 'Mansour', 'name_ar' => 'منصور']);
        $this->pastTheDoors(static fn () => $other->forceFill(['reviewer_deployment_id' => $one->id])->save());
        $order = $this->order($this->oursOffice, $one, ['stage' => Stage::Running->value]);

        $told = $this->in(fn () => app(StaffDesk::class)->wouldChange($one, 'move', ['to' => D::RETIRED, 'reason' => 'Not needed'], $this->chair));
        $this->assertEqualsCanonicalizing(['work_is_in_hand', 'somebody_has_to_review_in_its_place'], $told->problems);
        $this->assertSame(1, $told->openOrders);
        $this->assertContains('work_is_in_hand', $this->act($one, D::RETIRED, $this->chair, 'Not needed'));
        $this->assertSame(D::ACTIVE, $one->refresh()->state);

        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update(['stage' => Stage::Cancelled->value, 'stage_reason' => 'Invented']));
        $this->assertSame([], $this->act($one, D::RETIRED, $this->chair, 'Not needed', ['successor' => $third]));
        $this->assertSame((int) $third->id, (int) $other->refresh()->reviewer_deployment_id);

        // Back as a draft, with the old version kept, to be tested and approved anew.
        $this->assertSame([], $this->act($one, D::DRAFT, $this->studio));
        $this->assertSame(D::DRAFT, $one->refresh()->state);
        $this->assertGreaterThanOrEqual(1, $this->pastTheDoors(static fn (): int => $one->versions()->count()));
    }

    #[Test]
    public function a_new_version_leaves_the_one_in_force_at_work_until_it_is_approved(): void
    {
        $one = $this->drafted();
        $this->toWork($one);
        $first = $one->refresh()->version_id;

        [$second, $problems] = $this->in(fn (): array => app(StaffDesk::class)->newVersion($one, ['tone' => 'brief'], $this->studio));
        $this->assertSame([], $problems);
        $this->assertSame([2, V::DRAFT, $first], [$second->number, $second->state, $one->refresh()->version_id]);
        $this->assertSame(['one_version_is_open'], $this->in(fn (): array => app(StaffDesk::class)->newVersion($one, [], $this->studio))[1]);

        // It widens nothing, so the tests of the version in force hold for it.
        foreach ([[V::TESTING, $this->studio], [V::IN_REVIEW, $this->studio]] as [$to, $by]) {
            $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->moveVersion($second->refresh(), $to, $by, $one->refresh())), $to);
        }

        $this->assertSame([], $this->in(fn (): array => app(StaffDesk::class)->moveVersion($second->refresh(), V::APPROVED, $this->chair, $one->refresh(), null, ['seen' => $second->digest])));
        $this->assertSame([D::ACTIVE, (int) $second->id], [$one->refresh()->state, (int) $one->version_id]);
        $this->assertSame(V::REPLACED, $this->pastTheDoors(static fn (): string => V::query()->findOrFail($first)->state));
    }

    #[Test]
    public function a_skill_that_changed_since_the_version_was_handed_in_stands_in_the_way_of_its_approval(): void
    {
        $one = $this->drafted();
        $this->act($one, D::TESTING, $this->studio);
        $this->act($one, D::IN_REVIEW, $this->studio);
        $this->skillsAreThere(2);

        $this->assertSame(['skill_has_changed'], $this->approve($one, $this->chair, $this->in(fn (): string => $this->last($one)->digest)));
    }

    #[Test]
    public function what_would_change_is_told_and_changes_nothing(): void
    {
        $one = $this->employ($this->oursOffice);
        $before = fn (): array => $this->pastTheDoors(static fn (): array => [$one->refresh()->getAttributes(), WorkforceEvent::query()->count(), AuditLog::query()->withoutGlobalScopes()->count()]);
        $stood = $before();

        $told = $this->in(fn () => app(StaffDesk::class)->wouldChange($one, 'move', ['to' => D::SUSPENDED, 'reason' => 'Invented'], $this->guard));
        $this->assertSame([], $told->problems);
        $this->assertContains(['what' => 'state', 'from' => D::ACTIVE, 'to' => D::SUSPENDED], $told->changes);
        $this->assertEquals($stood, $before());
    }

    #[Test]
    public function whoever_looked_at_something_older_decides_nothing_and_each_move_is_told_and_on_the_trail(): void
    {
        $one = $this->employ($this->oursOffice);
        $old = $this->pastTheDoors(static fn (): D => D::query()->findOrFail($one->id));
        $this->assertSame([], $this->act($one, D::SUSPENDED, $this->guard, 'Invented'));
        $this->assertSame(['changed_meanwhile'], $this->in(fn (): array => app(StaffDesk::class)->move($old, D::RETIRED, $this->chair, 'Invented')));

        $event = $this->pastTheDoors(static fn (): WorkforceEvent => WorkforceEvent::query()->where('deployment_id', $one->id)->latest('id')->firstOrFail());
        $this->assertStringNotContainsString('Invented', (string) json_encode($event->getAttributes()));
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('action', 'workforce.employee.state_changed')->count());
    }

    private function drafted(?User $by = null): D
    {
        $by ??= $this->studio;

        return $this->inOffice($this->oursOffice, $by, function () use ($by): D {
            [$one, $problems] = app(StaffDesk::class)->draft($this->oursOffice, new EmployeeDraft('financial_analyst', place: [
                'department_id' => $this->department(), 'manager_user_id' => $this->owner->id, 'reviewer_user_id' => $this->insider->id, 'responsible_user_id' => $this->owner->id,
            ]), $by);
            $this->assertSame([], $problems);

            return $one;
        });
    }

    private function department(): int
    {
        return (int) WorkforceDepartment::query()->firstOrCreate(['office_id' => $this->oursOffice->id, 'key' => 'finance'], ['name_en' => 'Finance', 'name_ar' => 'المالية'])->id;
    }

    private function toWork(D $one): void
    {
        $this->assertSame([], $this->act($one, D::TESTING, $this->studio));
        $this->assertSame([], $this->act($one, D::IN_REVIEW, $this->studio));
        $this->assertSame([], $this->approve($one, $this->chair, $this->in(fn (): string => $this->last($one)->digest)));
        $this->assertSame([], $this->act($one, D::ACTIVE, $this->chair));
    }

    private function last(D $one): V
    {
        return $one->versions()->firstOrFail();
    }

    /** @return list<string> */
    private function act(D $one, string $to, ?User $by, ?string $why = null, array $with = []): array
    {
        return $this->in(fn (): array => app(StaffDesk::class)->move($one->refresh(), $to, $by, $why, $with));
    }

    /** @return list<string> */
    private function approve(D $one, User $by, ?string $seen): array
    {
        return $this->in(fn (): array => app(StaffDesk::class)->moveVersion($this->last($one), V::APPROVED, $by, $one->refresh(), null, ['seen' => $seen]));
    }

    private function in(\Closure $work): mixed
    {
        return $this->inOffice($this->oursOffice, $this->owner, $work);
    }
}
