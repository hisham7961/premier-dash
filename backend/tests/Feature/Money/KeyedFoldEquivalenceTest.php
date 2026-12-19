<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Domain\Access\Permissions;
use App\Domain\Money\RateCalendar;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The customer list, answered twice: converted in PHP and converted in the database.
 *
 * `MoneyAggregator::sumByKey()` has two paths. One folds each (customer, currency, day, company)
 * cell in `MoneySum`; the other joins the rate calendar and converts inside PostgreSQL. The
 * second exists only because the first does work proportional to the ledger rather than to the
 * answer — 118,066 cells for 6,000 customers on the production-volume benchmark — and it is
 * worth having only if the two cannot be told apart from outside.
 *
 * So this suite does not check the figures against hand-calculated values; {@see
 * \Tests\Feature\Analytics\CustomerMoneyGroupingTest} does that, on this same fixture, and would
 * fail first if a figure were wrong. This checks something narrower and harder: that the whole
 * response is byte-for-byte the same whichever path produced it — every value, every state,
 * every reason, every record count, in the same order.
 *
 * The fixture is that suite's, deliberately. June 2026, two companies keeping books in two
 * currencies, one customer trading in both:
 *
 *   Crescent Hospital   (partner 3000)   1,000.000 KWD and 1,225.00 AED ordered; 612.50 AED open
 *   Marina Clinic       (partner 4000)     500.000 KWD ordered;            200.000 KWD open
 */
final class KeyedFoldEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $kuwait;

    private int $gulf;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->kuwait = $first->id;
        $this->gulf = $second->id;

        $this->partner(3000, 'Crescent Hospital');
        $this->partner(4000, 'Marina Clinic');

        $this->order('SO-A', 3000, $this->kuwait, '1000.000', 'KWD');
        $this->order('SO-B', 3000, $this->gulf, '1225.00', 'AED');
        $this->order('SO-C', 4000, $this->kuwait, '500.000', 'KWD');

        $this->invoice('INV-B', 3000, $this->gulf, '612.50', 'AED');
        $this->invoice('INV-C', 4000, $this->kuwait, '200.000', 'KWD');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function questions(): array
    {
        return [
            'the default ranking, by revenue' => ['', true],
            'ranked by open balance, which has to rank everyone' => ['&sort=balance', true],
            'a page that is not the first' => ['&per_page=1&page=2', true],
            'sorted by name, which never needed the fold' => ['&sort=name', true],
            'with no rate recorded, so one customer cannot be priced' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('questions')]
    public function both_folds_answer_identically(string $query, bool $withRate): void
    {
        if ($withRate) {
            $this->rate('12.25');
        }

        $inPhp = $this->list($query, calendar: false);
        $inDatabase = $this->list($query, calendar: true);

        self::assertSame(
            json_encode($inPhp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            json_encode($inDatabase, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );
    }

    #[Test]
    public function a_nought_carrying_no_currency_code_costs_neither_fold_its_figure(): void
    {
        // Nought is nought in every currency and needs no rate. All three folds in this codebase
        // are supposed to know that — the SQL counts such a cell as `zeroes_` rather than
        // `dirty_` and lets the group through, and `QueryEngine::foldMoney` exempts it — but
        // `MoneySum::add` tested the currency code before it tested the amount, so one zero
        // subtotal with a blank code reported the whole metric unavailable on the PHP path and
        // priced normally on the database path. The two answers differed, and the difference was
        // "we cannot tell you your revenue".
        $this->rate('12.25');
        $this->order('SO-D', 4000, $this->kuwait, '0.000', '');

        $inPhp = $this->list('', calendar: false);
        $inDatabase = $this->list('', calendar: true);

        self::assertSame(
            json_encode($inPhp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            json_encode($inDatabase, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );

        // And the figure is still a figure, not an apology: Marina Clinic's 500 dinars stand.
        $rows = array_column($inPhp, null, 'id');
        self::assertSame('ok', $rows[$this->identity(4000)]['revenue']['state']);
        self::assertSame('500.000', $rows[$this->identity(4000)]['revenue']['value']);
    }

    #[Test]
    public function a_real_amount_carrying_no_currency_code_still_stops_both_folds(): void
    {
        // The other half of the same rule, so the exemption above cannot be read as "a blank
        // currency code is fine". It is fine for nought and for nothing else: an amount nobody
        // can price makes the figure short, and short is the one thing this platform will not
        // quietly report.
        $this->rate('12.25');
        $this->order('SO-E', 4000, $this->kuwait, '75.000', '');

        $inPhp = $this->list('', calendar: false);
        $inDatabase = $this->list('', calendar: true);

        self::assertSame(
            json_encode($inPhp, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            json_encode($inDatabase, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );

        $rows = array_column($inPhp, null, 'id');
        self::assertNotSame('ok', $rows[$this->identity(4000)]['revenue']['state']);
    }

    #[Test]
    public function the_two_currency_customer_is_the_one_being_compared(): void
    {
        // A fixture in one currency would never reach either fold, and the suite would be
        // comparing two copies of the fast-and-wrong-for-the-wrong-reason path.
        $this->rate('12.25');

        $rows = array_column($this->list('', calendar: true), null, 'id');

        self::assertSame('1100.000', $rows[$this->identity(3000)]['revenue']['value']);
        self::assertSame(['AED', 'KWD'], $this->sortedCurrencies($rows[$this->identity(3000)]['revenue']));
    }

    #[Test]
    public function the_database_path_is_the_one_being_measured(): void
    {
        $this->rate('12.25');

        RateCalendar::make()->rebuild();
        $this->app->forgetScopedInstances();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->list('&sort=balance', calendar: null);
        DB::disableQueryLog();

        $sql = implode(' ', array_column(DB::getQueryLog(), 'query'));

        self::assertStringContainsString(RateCalendar::TABLE, $sql, 'the rate calendar was never joined');
        self::assertStringContainsString('premier_convert_money', $sql, 'nothing was converted in the database');
    }

    #[Test]
    public function a_customer_whose_rate_is_missing_sends_the_whole_question_back_to_php(): void
    {
        // No rate at all. The database path cannot price Crescent's dirhams, and a figure short
        // by that leg would rank it on the half of its trade that happened to be convertible.
        // It must decline the whole question rather than answer the customers it can.
        RateCalendar::make()->rebuild();
        $this->app->forgetScopedInstances();

        $rows = array_column($this->list('', calendar: null), null, 'id');

        self::assertSame('unavailable', $rows[$this->identity(3000)]['revenue']['state']);
        self::assertSame('missing_exchange_rate', $rows[$this->identity(3000)]['revenue']['reason']);
        self::assertSame('500.000', $rows[$this->identity(4000)]['revenue']['value']);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  bool|null  $calendar  true to build it, false to remove it, null to leave it alone
     * @return list<array<string, mixed>>
     */
    /**
     * A counterparty identity as the customer list now keys it: `<connectionId>:<odooId>`.
     *
     * An Odoo id names a partner only inside one Odoo database, so the id these rows were keyed
     * on could not tell two accounts' customers apart.
     */
    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    private function list(string $query, ?bool $calendar): array
    {
        if ($calendar === true) {
            RateCalendar::make()->rebuild();
        } elseif ($calendar === false) {
            DB::table(RateCalendar::STATE_TABLE)->delete();
        }

        // Both the aggregator and the conversion are bound `scoped`, and the second memoises
        // whether the calendar is fresh. A request that followed a rebuild inside the same
        // container would read the answer from before it.
        $this->app->forgetScopedInstances();

        $user = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::REPORTS_VIEW_COMBINED],
            [$this->kuwait, $this->gulf],
        );

        $response = $this->actingAs($user)->getJson(
            $this->acrossCompanies('/api/v1/customers?range=custom&start=2026-06-01&end=2026-06-30'.$query),
        );

        $response->assertOk();

        return $response->json('data');
    }

    /**
     * @param  array<string, mixed>  $metric
     * @return list<string>
     */
    private function sortedCurrencies(array $metric): array
    {
        /** @var list<string> $currencies */
        $currencies = $metric['meta']['currencies'] ?? [];
        sort($currencies);

        return $currencies;
    }

    private function partner(int $odooId, string $name): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->kuwait,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);
    }

    private function order(string $number, int $partnerOdooId, int $companyId, string $amount, string $currency): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'state' => 'sale',
            'date_order' => CarbonImmutable::parse('2026-06-05 09:00:00'),
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'invoice_status' => 'invoiced',
        ]);
    }

    private function invoice(string $number, int $partnerOdooId, int $companyId, string $residual, string $currency): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'partial',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => $residual,
            'amount_tax' => '0.000',
            'amount_total' => $residual,
            'amount_total_signed' => $residual,
            'amount_residual' => $residual,
            'amount_residual_signed' => $residual,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
        ]);
    }

    private function rate(string $rate): void
    {
        foreach ([['AED', 'KWD', $rate], ['KWD', 'AED', (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp)]] as [$currency, $base, $value]) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'currency_code' => $currency,
                'base_currency_code' => $base,
                'rate_date' => '2026-06-05',
                'rate' => $value,
                'inverse_rate' => (string) BigDecimal::one()->dividedBy($value, 12, RoundingMode::HalfUp),
                'source' => 'test',
            ]);
        }
    }
}
