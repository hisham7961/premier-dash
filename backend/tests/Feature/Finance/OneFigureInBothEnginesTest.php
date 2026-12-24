<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\PostsExpensesOfUnknownKind;
use Tests\TestCase;

/**
 * The dashboard and the reports are read by two engines. Over two companies in two currencies, a dirham at
 * 0.08 of a dinar, each figure of the books has one value, one state and one reason in both.
 */
final class OneFigureInBothEnginesTest extends TestCase
{
    use KeepsBooks;
    use PostsExpensesOfUnknownKind;
    use RefreshDatabase;

    private const FIGURES = [
        'ledger_revenue' => 'ledgerRevenue', 'operating_expenses' => 'operatingExpenses',
        'unclassified_expenses' => 'unclassifiedExpenses', 'operating_profit' => 'operatingProfit',
    ];

    private Company $dinars;

    private Company $dirhams;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [$connection, $this->dinars, $this->dirhams] = $this->seedCompanies();
        CurrencyRate::query()->create([
            'odoo_connection_id' => $connection->id, 'company_id' => null, 'currency_code' => 'AED', 'base_currency_code' => 'KWD',
            'rate_date' => '2026-06-01', 'rate' => '12.5', 'inverse_rate' => '0.08', 'synced_at' => now(),
        ]);
        $this->reader = $this->userWithEverything([$this->dinars->id, $this->dirhams->id]);
        $this->actingAs($this->reader);
    }

    /** @return array<string, array{list<array{0: string, 1: ?string, 2: string}>, array<string, array{?string, string, ?string}>}> */
    public static function books(): array
    {
        return [
            // 1,000 + 1,200 x 0.08; 70 + 120 x 0.08; 30 + 24 x 0.08; and 200 + 240 x 0.08 for what was sold.
            'both with an expense of unknown kind' => [
                [['dinars', 'income', '-1000'], ['dinars', 'expense_direct_cost', '200'], ['dinars', 'expense', '70'], ['dinars', null, '30'],
                    ['dirhams', 'income', '-1200'], ['dirhams', 'expense_direct_cost', '240'], ['dirhams', 'expense', '120'], ['dirhams', null, '24']],
                ['ledger_revenue' => ['1096.000', 'ok', null], 'operating_expenses' => ['79.600', 'estimated', null],
                    'unclassified_expenses' => ['31.920', 'ok', null], 'operating_profit' => ['797.200', 'estimated', null]],
            ],
            'the unknown kind in the other company alone' => [
                [['dinars', 'income', '-1000'], ['dinars', 'expense_direct_cost', '200'], ['dinars', 'expense', '70'], ['dirhams', null, '24']],
                ['ledger_revenue' => ['1000.000', 'ok', null], 'operating_expenses' => ['70.000', 'estimated', null],
                    'unclassified_expenses' => ['1.920', 'ok', null], 'operating_profit' => ['730.000', 'estimated', null]],
            ],
            'an unknown kind and nothing else' => [
                [['dinars', null, '30']],
                ['ledger_revenue' => ['0.000', 'ok', null], 'operating_expenses' => ['0.000', 'estimated', null],
                    'unclassified_expenses' => ['30.000', 'ok', null], 'operating_profit' => [null, 'unavailable', 'accounts_not_classified']],
            ],
            'books nobody has read' => [
                [],
                array_fill_keys(array_keys(self::FIGURES), [null, 'unavailable', 'never_synced']),
            ],
        ];
    }

    /**
     * @param  list<array{0: string, 1: ?string, 2: string}>  $postings
     * @param  array<string, array{?string, string, ?string}>  $expected
     */
    #[Test]
    #[DataProvider('books')]
    public function each_figure_has_one_value_one_state_and_one_reason(array $postings, array $expected): void
    {
        foreach ($postings as $n => [$whose, $type, $amount]) {
            $this->posting($this->{$whose}, $this->account($this->{$whose}, $n + 1, 'Account '.$n, $type, $type === 'income' ? 'income' : 'expense'), '2026-06-05', $amount);
        }

        KpiCacheVersion::bump();

        self::assertSame($expected, $this->onTheDashboard());
        self::assertSame($expected, $this->inTheReports());
    }

    #[Test]
    public function a_company_that_sold_goods_and_posted_no_cost_of_them_is_not_hidden_by_one_that_did(): void
    {
        foreach ([['dinars', 'income', '-1000'], ['dinars', 'expense_direct_cost', '200'], ['dirhams', 'expense', '120']] as $n => [$whose, $type, $amount]) {
            $this->posting($this->{$whose}, $this->account($this->{$whose}, $n + 1, 'Account '.$n, $type, $type === 'income' ? 'income' : 'expense'), '2026-06-05', $amount);
        }

        $sold = Product::query()->create([
            'odoo_connection_id' => $this->dirhams->odoo_connection_id, 'odoo_id' => 4001, 'name' => 'Consulting', 'product_type' => 'service',
        ]);
        $this->document($this->dirhams, '2026-06-05', '1200.00');
        InvoiceItem::query()->withoutGlobalScopes()->update(['product_id' => $sold->id]);
        KpiCacheVersion::bump();

        // Services have no cost of goods to miss. 1,096 less 200, and less 120 x 0.08.
        self::assertSame(['896.000', 'ok'], $this->figure('grossProfit'));
        self::assertSame(['886.400', 'ok', null], $this->inTheReports()['operating_profit']);

        $sold->update(['name' => 'Desk lamp', 'product_type' => 'consu']);
        KpiCacheVersion::bump();

        self::assertSame(['896.000', 'estimated'], $this->figure('grossProfit'));
        self::assertSame(['81.75', 'estimated'], $this->figure('grossMarginPercent'));
        self::assertSame(['886.400', 'estimated'], $this->figure('netProfit'));
        self::assertSame(['886.400', 'estimated', null], $this->onTheDashboard()['operating_profit']);
        self::assertSame(['886.400', 'estimated', null], $this->inTheReports()['operating_profit']);

        // By company it is said of the one it is true of: the other keeps its own certainty.
        $rows = $this->getJson('/api/v1/analytics/query?companies=all&metrics[]=operating_profit&dimensions[]=company&range=custom&start=2026-06-01&end=2026-06-30')->assertOk()->json('data.rows');
        self::assertEqualsCanonicalizing([['800.000', 'ok'], [null, 'unavailable']], array_map(static fn (array $row): array => [
            $row['metrics']['operating_profit']['value'] ?? null, $row['metrics']['operating_profit']['state'],
        ], $rows));
    }

    /** @return array{?string, string} */
    private function figure(string $which): array
    {
        $figure = $this->metric($which);

        return [$figure->decimal(), $figure->state];
    }

    /** @return array<string, array{?string, string, ?string}> */
    private function onTheDashboard(): array
    {
        return array_map(function (string $which): array {
            $figure = $this->metric($which);

            return [$figure->decimal(), $figure->state, $figure->reason];
        }, self::FIGURES);
    }

    private function metric(string $which): Metric
    {
        return app(FinanceMetrics::class)->{$which}(MetricContext::from(
            $this->contextFor($this->reader, [$this->dinars->id, $this->dirhams->id]), DateRange::of('2026-06-01', '2026-06-30'),
        ));
    }

    /** @return array<string, array{?string, string, ?string}> */
    private function inTheReports(): array
    {
        $totals = $this->getJson('/api/v1/analytics/query?companies=all&'.implode('&', array_map(static fn (string $id): string => 'metrics[]='.$id, array_keys(self::FIGURES)))
            .'&range=custom&start=2026-06-01&end=2026-06-30')->assertOk()->json('data.totals');

        return array_map(static fn (string $id): array => [$totals[$id]['value'] ?? null, $totals[$id]['state'], $totals[$id]['reason'] ?? null], array_combine(array_keys(self::FIGURES), array_keys(self::FIGURES)));
    }
}
