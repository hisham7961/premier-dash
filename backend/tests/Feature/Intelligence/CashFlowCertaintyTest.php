<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\CashFlow\BalanceChain;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Money\Money;
use App\Models\ExpenseAccountCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * What the cash forecast takes for a payment, and how sure the balances are that rest on it.
 */
final class CashFlowCertaintyTest extends TestCase
{
    use BuildsACashLedger;
    use RefreshDatabase;

    private const SIX_MONTHS = ['2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01', '2026-07-01'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCashLedger();
        $this->actingAs($this->userWithEverything([$this->companyId]));
    }

    #[Test]
    public function depreciation_is_no_payment_and_is_not_forecast_as_one(): void
    {
        $this->chargedMonthly(6900, 'Depreciation of equipment', 'expense_depreciation');

        $data = $this->forecast();

        self::assertSame('0.000', $data['inputs']['recurring_costs']['in_window']['value']);
        self::assertSame([], $data['inputs']['recurring_costs']['series']);
        self::assertSame($data['closing_cash']['value'], $data['closing_cash_with_assumptions']['value']);
    }

    #[Test]
    public function an_account_somebody_here_gave_to_depreciation_is_not_forecast_either(): void
    {
        $this->chargedMonthly(6900, 'Wear of vehicles', 'expense');
        self::assertCount(1, $this->forecast()['inputs']['recurring_costs']['series']);

        ExpenseAccountCategory::query()->withoutGlobalScopes()->updateOrCreate(
            ['accounting_account_id' => DB::table('accounting_accounts')->where('odoo_id', 6900)->value('id')],
            ['company_id' => $this->companyId, 'category' => ExpenseCategory::DEPRECIATION, 'source' => 'manual'],
        );
        DB::table('accounting_entry_lines')->where('account_odoo_id', 6900)
            ->update(['accounting_account_id' => DB::table('accounting_accounts')->where('odoo_id', 6900)->value('id')]);

        self::assertSame([], $this->forecast()['inputs']['recurring_costs']['series']);
    }

    #[Test]
    public function a_cost_whose_kind_is_not_known_stays_in_the_forecast_and_marks_it(): void
    {
        $this->chargedMonthly(6900, 'Sundry', null);

        $data = $this->forecast();

        self::assertSame('1000.000', $data['inputs']['recurring_costs']['in_window']['value']);
        self::assertStringContainsString('what kind of expense', $data['inputs']['recurring_costs']['in_window']['basis']);
        self::assertStringContainsString('ما نوع المصروف', $data['closing_cash_with_assumptions']['basis_ar']);
    }

    #[Test]
    public function a_balance_that_rests_on_assumptions_is_not_stated_as_a_fact(): void
    {
        $this->chargedMonthly(5100, 'Rent', 'expense');

        $data = $this->forecast();

        self::assertSame(['1000.000', 'estimated'], [$data['buckets'][0]['assumed_outflow']['value'], $data['buckets'][0]['assumed_outflow']['state']]);
        self::assertSame(
            ['estimated', 'estimated', 'estimated'],
            [$data['closing_cash_with_assumptions']['state'], $data['minimum_cash_with_assumptions']['state'], $data['buckets'][0]['closing_with_assumptions']['state']],
        );
        self::assertSame(['ok', 'ok'], [$data['closing_cash']['state'], $data['minimum_cash']['state']], 'the balance of the records rests on none');
        self::assertStringContainsString('repeated in the ledger', $data['closing_cash_with_assumptions']['basis']);
    }

    #[Test]
    public function a_balance_is_as_sure_as_the_records_until_an_assumption_falls_due(): void
    {
        $chain = new BalanceChain(Metric::ok(Money::of('100', 'KWD')), 'KWD');
        $of = static fn (string $amount): Metric => Metric::ok(Money::of($amount, 'KWD'));
        $guess = static fn (string $amount): Metric => Metric::estimated(Money::of($amount, 'KWD'), 'Somebody supposed it.', basisAr: 'افترضه أحدهم.');

        // 100, 40 paid, 60 left; then 50 comes in and 10 is supposed to leave.
        $first = $chain->step('w1', $of('0'), $of('40'), [$guess('0')]);
        $second = $chain->step('w2', $of('50'), $of('0'), [$guess('10')]);

        self::assertSame(['ok', 'ok', 'estimated'], [$first['closing']->state, $second['opening']->state, $second['closing']->state]);
        self::assertSame('100.000', $second['closing']->money()?->toResponseString());
        self::assertSame(['60.000', 'ok'], [$chain->minimum()->money()?->toResponseString(), $chain->minimum()->state], 'the lowest balance came before the supposition');
        self::assertTrue($chain->closing()->isEstimated());
    }

    private function chargedMonthly(int $account, string $name, ?string $kind): void
    {
        $this->expenseAccount($account, (string) $account, $name);
        $this->monthlySeries(1, self::SIX_MONTHS, '1000', $account, null);

        DB::table('accounting_accounts')->where('odoo_id', $account)->update(['account_type' => $kind]);
        DB::table('accounting_entry_lines')->where('account_odoo_id', $account)->update(['account_type' => $kind]);
    }

    /** @return array<string, mixed> */
    private function forecast(): array
    {
        return $this->getJson('/api/v1/analytics/cash-flow?horizon=30&grain=month&basis='.Stratum::CONFIRMED)->assertOk()->json('data');
    }
}
