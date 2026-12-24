<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Intelligence\WhatIf\Lever;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAProfitAndLoss;
use Tests\TestCase;

final class WhatIfBreakEvenTest extends TestCase
{
    use BuildsAProfitAndLoss;
    use RefreshDatabase;

    private const URL = '/api/v1/analytics/what-if?range=custom&start=2026-05-01&end=2026-05-31';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedProfitAndLoss();
        $this->actingAs($this->userWithEverything([$this->companyId]));
    }

    #[Test]
    public function break_even_is_not_worked_out_from_a_rounded_margin(): void
    {
        // 90,000 sold, 60,000 cost, 30,000 expenses: net profit nought, so break-even IS 90,000.
        DB::table('accounting_entry_lines')->where('account_type', 'income')->update(['credit' => '90000.000', 'balance' => '-90000.000']);
        DB::table('accounting_entry_lines')->where('account_type', 'expense')->update(['debit' => '30000.000', 'balance' => '30000.000']);

        $data = $this->ask([['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 0]]);

        self::assertSame('0.000', $data['scenario']['net_profit']['value']);
        self::assertSame(['90000.000', '0.000'], [$data['break_even']['revenue']['value'], $data['break_even']['distance']['value']]);
    }

    #[Test]
    public function a_period_of_reversals_gets_no_healthy_margin_and_no_break_even(): void
    {
        // Revenue -2,100 and cost 800: a gross loss of 2,900, which over the revenue would read as 138.10 %.
        DB::table('accounting_entry_lines')->where('account_type', 'income')->update(['credit' => '0', 'debit' => '2100.000', 'balance' => '2100.000']);
        DB::table('accounting_entry_lines')->where('account_type', 'expense_direct_cost')->update(['debit' => '800.000', 'balance' => '800.000']);

        $data = $this->ask([['lever' => Lever::PURCHASE_COST, 'change_percent' => 10]]);

        self::assertSame('unavailable', $data['baseline']['gross_margin_percent']['state']);
        self::assertSame(
            ['unavailable', 'unavailable'],
            [$data['scenario']['gross_margin_percent']['state'], $data['break_even']['revenue']['state']],
        );
        self::assertSame($data['baseline']['gross_margin_percent']['detail'], $data['scenario']['gross_margin_percent']['detail']);
        self::assertSame($data['baseline']['gross_margin_percent']['detail_ar'], $data['break_even']['revenue']['detail_ar']);
    }

    #[Test]
    public function a_margin_too_thin_to_be_shown_still_has_a_break_even_point(): void
    {
        // 100,000 sold at a cost of 99,996: a margin of 0.004 %, shown as 0.00. Expenses of 1 are covered at 25,000.
        DB::table('accounting_entry_lines')->where('account_type', 'expense_direct_cost')->update(['debit' => '99996.000', 'balance' => '99996.000']);
        DB::table('accounting_entry_lines')->where('account_type', 'expense')->update(['debit' => '1.000', 'balance' => '1.000']);

        $data = $this->ask([['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 0]]);

        self::assertSame(['0.00', '25000.000'], [$data['scenario']['gross_margin_percent']['value'], $data['break_even']['revenue']['value']]);
    }

    #[Test]
    public function what_a_measured_figure_is_doubted_for_is_said_of_the_figures_simulated_from_it(): void
    {
        DB::table('accounting_entry_lines')->where('account_type', 'expense')->update(['account_type' => null]);

        $data = $this->ask([['lever' => Lever::OPERATING_EXPENSES, 'change_percent' => 10]]);

        self::assertStringContainsString('what kind of expense', $data['scenario']['operating_expenses']['basis']);
        self::assertStringContainsString('ما نوع المصروف', $data['scenario']['gross_profit']['basis_ar']);
        self::assertSame(1, substr_count($data['scenario']['net_profit']['basis'], 'Simulated:'));
    }

    /**
     * @param  list<array<string, mixed>>  $assumptions
     * @return array<string, mixed>
     */
    private function ask(array $assumptions): array
    {
        return $this->postJson(self::URL, ['assumptions' => $assumptions])->assertOk()->json('data');
    }
}
