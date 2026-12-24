<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\Statement;
use App\Models\Company;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

final class ResultWithoutCostOfSalesTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $company;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');

        // November: 1,000 earned, 300 spent, and nothing posted as the cost of what was sold.
        $this->journalEntry($this->company, '2026-11-05', [['1010', '1000', '0'], ['4000', '0', '1000']], 'bank');
        $this->journalEntry($this->company, '2026-11-15', [['6000', '300', '0'], ['1010', '0', '300']], 'bank');

        $this->reader = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->reader);
        $this->contextFor($this->reader, [$this->company->id]);
    }

    #[Test]
    public function the_result_of_a_company_that_sells_services_stands_in_both_statements(): void
    {
        $sheet = $this->draw(FinancialStatements::BALANCE_SHEET)->line('result_of_period')?->amount('amount');
        $profitAndLoss = $this->draw(FinancialStatements::PROFIT_AND_LOSS);

        self::assertTrue($sheet?->isEqualTo('700'));
        self::assertTrue($profitAndLoss->line('net_profit')?->amount('amount')?->isEqualTo('700'));
        self::assertNull($profitAndLoss->line('gross_profit')?->amount('amount'), 'what was made on the sales themselves is not known');
    }

    #[Test]
    public function the_result_of_a_company_that_sells_services_is_certain(): void
    {
        $net = $this->net();

        self::assertSame(['ok', '700.000'], [$net->state, $net->money()?->toResponseString()]);
        self::assertFalse($net->meta['cost_of_sales_posted']);
    }

    #[Test]
    public function the_result_is_doubted_where_goods_were_invoiced_and_no_cost_of_them_is_posted(): void
    {
        $product = Product::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 4001,
            'name' => 'Desk lamp', 'product_type' => 'service',
        ]);
        $this->document($this->company, '2026-11-05', '1000.000');
        InvoiceItem::query()->withoutGlobalScopes()->update(['product_id' => $product->id]);
        $before = $this->net();

        $product->update(['product_type' => 'consu']);
        $after = $this->net();

        self::assertSame('ok', $before->state, 'a service has no cost of goods to miss');
        self::assertTrue($after->isEstimated());
        self::assertSame($before->money()?->toResponseString(), $after->money()?->toResponseString());
        self::assertStringContainsString('may be lower', (string) $after->basisIn('en'));
        self::assertStringContainsString('أقل من هذا', (string) $after->basisIn('ar'));
    }

    private function net(): Metric
    {
        return app(FinanceMetrics::class)->netProfit(
            MetricContext::from($this->contextFor($this->reader, [$this->company->id]), DateRange::of('2026-11-01', '2026-11-30'), 'KWD'),
        );
    }

    private function draw(string $kind): Statement
    {
        return app(FinancialStatements::class)->of($kind, $this->company, '2026-11-01', '2026-11-30');
    }
}
