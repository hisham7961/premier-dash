<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Governance;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions as P;
use App\Domain\Access\WhoPays;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Governance\PolicyDesk;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** Money is spent for an employee where a person who may, the budget of the office and its rules all allow it. */
final class PayingForAnEmployeeTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    private WorkforceDeployment $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooksOfCost();
        $this->employee = $this->employ($this->oursOffice, ['permissions' => [P::STRATEGY_VIEW]]);
    }

    #[Test]
    public function all_three_are_there(): void
    {
        $this->budget($this->oursOffice, '100');

        $this->assertNull($this->whyNot());
        $this->assertSame(WhoPays::NO_BUDGET_OF_THE_OFFICE, $this->whyNot(provider: 'another'), 'The budget names the sources it pays for.');
    }

    #[Test]
    public function without_a_person_who_may_spend_nobody_answers_for_it(): void
    {
        $this->budget($this->oursOffice, '100');

        $this->assertSame(WhoPays::NOBODY, $this->whyNot(payer: $this->insider));
        $this->assertSame(WhoPays::NOBODY, app(WhoPays::class)->whyNot(null, static fn (): bool => true));
    }

    #[Test]
    public function without_a_budget_of_the_office_the_right_of_a_person_is_not_enough(): void
    {
        $this->assertSame(WhoPays::NO_BUDGET_OF_THE_OFFICE, $this->whyNot());
    }

    #[Test]
    public function a_rule_of_the_office_goes_before_its_budget(): void
    {
        $this->budget($this->oursOffice, '100');
        $this->inOffice($this->oursOffice, $this->owner, fn (): array => app(PolicyDesk::class)->set($this->oursOffice, ['act' => 'spend', 'rule' => 'forbid', 'because' => 'Invented'], $this->owner));

        $this->assertSame(WhoPays::FORBIDDEN_BY_THE_OFFICE, $this->whyNot());
    }

    #[Test]
    public function where_the_money_of_the_office_rests_nothing_is_paid(): void
    {
        $this->budget($this->oursOffice, '100');
        $this->pastTheDoors(fn () => WorkforceHold::query()->create(['office_id' => $this->oursOffice->id, 'scope' => 'budget', 'kind' => 'pause', 'state' => 'asked', 'why' => 'Invented', 'asked_by' => $this->owner->id, 'asked_at' => now()]));

        $this->assertSame(WhoPays::MONEY_OF_THE_OFFICE_RESTS, $this->whyNot());
    }

    #[Test]
    public function a_person_at_their_own_work_needs_no_office(): void
    {
        $this->assertNull(app(WhoPays::class)->whyNot($this->owner, static fn (User $who): bool => $who->hasPermission(P::STRATEGY_ADMINISTER)));
        $this->assertSame(WhoPays::NOBODY, app(WhoPays::class)->whyNot($this->insider, static fn (User $who): bool => $who->hasPermission(P::STRATEGY_ADMINISTER)));
    }

    private function whyNot(?string $provider = 'invented', ?User $payer = null): ?string
    {
        $acting = $this->pastTheDoors(fn (): ActingFor => ActingFor::employee($this->employee, $this->insider, $this->oursOffice, [P::STRATEGY_VIEW]));

        // The employee holds the right to view alone. Whether the person may spend is asked of the person.
        return $this->atWork($acting, fn (): ?string => app(AuthorityCeiling::class)->within([P::STRATEGY_VIEW],
            fn (): ?string => app(WhoPays::class)->whyNot($payer ?? $this->owner, static fn (User $who): bool => $who->hasPermission(P::STRATEGY_ADMINISTER), $provider)));
    }
}
