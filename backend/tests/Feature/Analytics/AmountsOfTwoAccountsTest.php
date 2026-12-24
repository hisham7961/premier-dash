<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Support\Unavailable;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SalesTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * Amounts of companies kept in two Odoo accounts are added by a finished report of the group and
 * by no page beside it. A total over both says so; what stands for one company or one customer stands.
 *
 * July 2026: 1,003 invoiced, ordered, collected and aimed at in the first account, 409 in the second,
 * and a subscription of the same amount a month in each.
 */
final class AmountsOfTwoAccountsTest extends TestCase
{
    use RefreshDatabase;

    private Company $here;

    private Company $beside;

    private Company $there;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 09:00:00');
        $this->seedPermissions();
        [, $this->here, $this->beside] = $this->seedCompanies();
        $account = OdooConnection::query()->create([
            'name' => 'Second account', 'base_url' => 'https://second.odoo.example', 'provider' => 'mock', 'is_active' => true,
            'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1, 'page_size' => 100,
            'circuit_state' => 'closed', 'consecutive_failures' => 0, 'health_state' => 'unknown',
        ]);
        $this->there = Company::query()->create([
            'odoo_connection_id' => $account->id, 'odoo_id' => 1, 'name' => 'Third Company', 'currency_code' => 'KWD',
            'country_code' => 'KW', 'is_active' => true, 'sequence' => 9,
        ]);
        Sanctum::actingAs($this->userWithEverything([$this->here->id, $this->beside->id, $this->there->id]));
    }

    #[Test]
    #[TestWith(['KWD'])]
    #[TestWith(['AED'])]
    public function no_page_adds_the_amounts_of_two_accounts(string $currency): void
    {
        $this->there->update(['currency_code' => $currency]);
        $this->trades($this->here, '1003');
        $this->trades($this->there, '409');

        $finance = $this->both('finance')->json('data');
        $cash = $this->both('analytics/cash-flow')->json('data');
        $dashboard = $this->both('dashboard')->json('data');

        foreach ([
            'invoiced' => $finance['revenue']['net_invoiced_sales'],
            'result' => $finance['profitability']['net_profit'],
            'collected' => $finance['cash']['collections'],
            'cash' => $finance['cash']['cash_position'],
            'owed' => $finance['working_capital']['receivables'],
            'ordered' => $dashboard['headline']['confirmed_orders']['current'],
            'opening' => $cash['opening_cash'],
            'closing' => $cash['closing_cash'],
            'aimed at' => $dashboard['target']['target'],
            'reached' => $dashboard['target']['percent'],
        ] as $what => $figure) {
            self::assertSame(['unavailable', Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS], [$figure['state'], $figure['reason']], $what);
        }

        self::assertStringContainsString('2 Odoo accounts', (string) $dashboard['target']['target']['detail']);
    }

    #[Test]
    public function a_question_by_month_is_refused_and_the_same_by_company_is_answered(): void
    {
        $this->trades($this->here, '1003');
        $this->trades($this->there, '409');

        $months = $this->both('analytics/query', '&metrics[]=invoiced_revenue&metrics[]=collection_rate&grain=month')->json('data');
        $companies = $this->both('analytics/query', '&metrics[]=invoiced_revenue&dimensions[]=company')->json('data');

        self::assertSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $months['rows'][0]['metrics']['invoiced_revenue']['reason']);
        self::assertSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $months['totals']['invoiced_revenue']['reason']);
        self::assertSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $companies['totals']['invoiced_revenue']['reason']);
        self::assertEqualsCanonicalizing(['1003.000', '409.000'], array_column(array_column(array_column($companies['rows'], 'metrics'), 'invoiced_revenue'), 'value'));
    }

    #[Test]
    public function what_subscriptions_bring_in_a_month_is_not_added_and_their_number_is(): void
    {
        $this->trades($this->here, '1003');
        $this->trades($this->there, '409');

        $movement = $this->both('analytics/subscriptions/movement')->json('data');
        $series = $this->both('analytics/subscriptions/series')->json('data');

        self::assertSame([false, Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, null], [$movement['available'], $movement['reason'], $movement['closing']]);
        self::assertSame([false, []], [$series['available'], $series['points']]);

        $renewals = $this->both('analytics/subscriptions/renewals', '&days=30')->json('data');
        self::assertSame([2, null, false], [$renewals['count'], $renewals['total'], $renewals['is_complete']]);
        self::assertStringContainsString('2 Odoo accounts', $renewals['notes'][0]['en']);
        self::assertEqualsCanonicalizing(['1003.000', '409.000'], array_column($renewals['renewals'], 'recurring_monthly_converted'));
    }

    #[Test]
    public function two_companies_of_one_account_are_added_as_before(): void
    {
        $this->beside->update(['currency_code' => 'KWD']);
        $this->trades($this->here, '1003');
        $this->trades($this->beside, '409', 5000);

        $dashboard = $this->both('dashboard', '', $this->beside)->json('data');

        self::assertSame('1412.000', $dashboard['headline']['net_invoiced_sales']['current']['value']);
        self::assertSame('1412.000', $dashboard['target']['target']['value']);
        self::assertSame('100.00', $dashboard['target']['percent']['value']);
        self::assertSame('1412.000', $this->both('analytics/subscriptions/movement', '', $this->beside)->json('data.closing'));
    }

    #[Test]
    public function an_account_that_has_nothing_in_a_sum_takes_nothing_from_it(): void
    {
        $this->trades($this->here, '1003');

        self::assertSame('1003.000', $this->both('finance')->json('data.revenue.net_invoiced_sales.value'));
    }

    private function both(string $page, string $asking = '', ?Company $second = null): TestResponse
    {
        return $this->getJson('/api/v1/'.$page.'?companies='.$this->here->id.','.($second ?? $this->there)->id
            .'&start=2026-07-01&end=2026-07-31&range=custom&from=2026-07-01&to=2026-07-31&currency=KWD'.$asking)->assertOk();
    }

    private function trades(Company $company, string $amount, int $from = 1000): void
    {
        $books = (new MirroredBooks($company, $from))->readEverything();
        $clinic = $books->partner('Clinic', ['is_customer' => true]);
        $books->invoice('INV/1', '2026-07-05', ['untaxed' => $amount, 'partner' => $clinic]);
        $books->order('SO/1', '2026-07-05', [['subtotal' => $amount]], ['partner' => $clinic]);
        $bank = $books->bankJournal('BNK1');
        $books->statement($bank, $amount, [['2026-07-05', $amount]]);
        $contract = $books->subscription('SUB/1', ['2026-06-20' => ['3_progress', $amount]], $clinic);
        \DB::table('sales_orders')->where('id', $contract->id)->update(['next_invoice_date' => '2026-07-25']);
        if ($company->isNot($this->beside)) {
            $books->watched('2026-06-20', '2026-07-15');
        }

        $books->rate('AED', '2026-01-01', '12.0');
        $books->rate('KWD', '2026-01-01', '1.0');

        SalesTarget::query()->create([
            'company_id' => $company->id, 'period_type' => 'month', 'metric' => 'net_invoiced_sales',
            'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'target_amount' => $amount, 'currency_code' => $company->currency_code,
        ]);
    }
}
