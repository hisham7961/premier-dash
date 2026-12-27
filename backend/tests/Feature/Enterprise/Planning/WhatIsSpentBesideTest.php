<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Planning\WhatIsSpentBeside;
use App\Domain\Enterprise\WhatIf\TellsTheOutlookOfBudgets;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\Support\PlansOfTheWorld;
use Tests\TestCase;

/** What the scenario of a group takes from the approved budgets for costs that come beside goods, advertising and services. */
final class WhatIsSpentBesideTest extends TestCase
{
    use PlansOfTheWorld;
    use RefreshDatabase;

    private const array SEES = [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_TECHNOLOGY, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans(more: self::SEES);
        $ledger = new MirroredBooks($this->books['ours'], 70000);
        $rent = $ledger->account('expense', 'Invented rent', '6000');
        $bank = $ledger->account('asset_cash', 'Bank');

        // 500 of rent in each month of eighteen: the next months are seen to go the same way.
        for ($back = 1; $back <= 18; $back++) {
            $ledger->entry("BNK/{$back}", now()->startOfMonth()->subMonths($back)->addDays(4)->toDateString(), [[$rent, '500.000', '0'], [$bank, '0', '500.000']]);
        }
    }

    #[Test]
    public function the_running_costs_of_the_days_ahead_are_told_by_their_budget_and_by_nothing_where_there_is_none(): void
    {
        $this->assertNull($this->spent());
        $this->planned(['measure' => 'operating_expenses', 'total' => '12000']);
        // July and August, 500 each, whatever the budget says.
        $this->assertEqualsWithDelta(1000.0, $this->spent(), 1.0);
        $this->assertNull($this->spent('2026-12-01', '2027-01-31'), 'No budget speaks of January.');
        $this->assertNull($this->spent(by: $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::TARGETS_VIEW], [$this->books['ours']->id])));
    }

    /** 10 a day of advertising stands in the scenario by itself. Without a budget of it nobody can take it off. */
    #[Test]
    public function advertising_is_taken_off_by_its_own_budget_or_nothing_is_told(): void
    {
        $this->advertisesDaily('2025-01-01', '2026-06-09');
        $this->planned(['measure' => 'operating_expenses', 'total' => '12000']);
        $this->assertNull($this->spent());

        $this->planned(['total' => '3600']);
        $left = $this->spent();
        $this->assertNotNull($left);
        $this->assertEqualsWithDelta(1000.0 - 620.0, $left, 60.0);
    }

    private function spent(string $from = '2026-07-01', string $to = '2026-08-31', ?User $by = null): ?float
    {
        Cache::flush();
        $this->app->forgetScopedInstances();
        $told = app(TellsTheOutlookOfBudgets::class);
        $this->assertInstanceOf(WhatIsSpentBeside::class, $told);
        $amount = $told->plannedCosts($by ?? $this->insider, $this->ours, DateRange::of($from, $to), 'KWD')->money();

        return $amount === null ? null : (float) $amount->toDecimalString();
    }
}
