<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A metric's aggregation class is a claim about arithmetic, and this measures the claim.
 *
 * `settled_amount` is built from the same residual column as `outstanding_balance`, and the two
 * are declared differently: one additive, one semi-additive. That looks like an inconsistency
 * until you ask what each figure is attributed to. A balance belongs to a *date*, so adding it
 * across dates counts the same money once per date. Settled-on-invoices belongs to the
 * *invoice*, and an invoice falls in exactly one bucket however the period is cut, so the
 * monthly parts really do add to the period total.
 *
 * That is the difference the class encodes, and asserting it in a docblock is not the same as
 * measuring it. These tests cut one period two ways and compare, which is the only thing that
 * tells an additive metric from a semi-additive one.
 */
final class MetricAdditivityTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $company;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->company = $first;

        AccountingAccount::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 4001,
            'company_id' => $this->company->id,
            'code' => '1200',
            'name' => 'Trade receivables',
            'account_type' => 'asset_receivable',
            'synced_at' => now(),
        ]);

        // Three invoices in three months, each partly settled. Worked out on paper: of 600
        // invoiced, 350 has been settled and 250 is still outstanding.
        $this->invoice(7001, '2026-04-10', '100.000', residual: '0.000');
        $this->invoice(7002, '2026-05-10', '200.000', residual: '50.000');
        $this->invoice(7003, '2026-06-10', '300.000', residual: '200.000');

        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    #[Test]
    public function the_months_of_settled_invoicing_add_up_to_the_period(): void
    {
        $whole = $this->ask(['settled_amount']);
        $byMonth = $this->ask(['settled_amount'], Grain::MONTH);

        self::assertSame('350.000', $this->amount($whole->totals['settled_amount']));
        self::assertCount(3, $byMonth->rows);

        $summed = BigDecimal::zero();

        foreach ($byMonth->rows as $row) {
            $summed = $summed->plus(BigDecimal::of($this->amount($row->metrics['settled_amount'])));
        }

        self::assertSame(
            '350.000',
            (string) $summed->toScale(3),
            'The parts of an additive metric add to the whole, whatever the grain.',
        );
    }

    #[Test]
    public function each_invoice_lands_in_exactly_one_month(): void
    {
        $byMonth = $this->ask(['settled_amount'], Grain::MONTH);

        // 100 settled in April, 150 in May, 100 in June — each from one invoice, counted once.
        // This is the property that makes the figure additive: it is attributed to the document,
        // not read off the world at a date.
        self::assertSame(
            ['100.000', '150.000', '100.000'],
            array_map(fn ($row): string => $this->amount($row->metrics['settled_amount']), $byMonth->rows),
        );
    }

    #[Test]
    public function the_outstanding_balance_refuses_a_time_grain_because_it_is_a_balance(): void
    {
        // The other half of the same column, and the engine will not plot it over time. The two
        // live side by side in the registry and this is the line between them.
        try {
            $this->ask(['outstanding_balance'], Grain::MONTH);
            self::fail('Expected a balance to be refused a time grain.');
        } catch (InvalidAnalyticsQuery $e) {
            self::assertSame('grain', $e->field);
            self::assertStringContainsString('balance, not a flow', $e->getMessage());
        }
    }

    #[Test]
    public function the_settled_share_is_the_share_of_the_periods_own_invoicing(): void
    {
        // 350 of 600 is 58.3%, and it is a cohort figure: the share of *this period's* invoicing
        // settled so far, not the cash that arrived during the period. The description says so,
        // and this pins the arithmetic the description describes.
        $whole = $this->ask(['collection_rate']);

        self::assertSame('58.33', $this->amount($whole->totals['collection_rate']));
    }

    /** @param list<string> $metrics */
    private function ask(array $metrics, ?string $grain = null): QueryResult
    {
        $range = DateRange::of('2026-04-01', '2026-06-30');

        return $this->engine->run(
            AnalyticsQuery::fromArray(
                ['metrics' => $metrics, 'grain' => $grain, 'limit' => 50, 'totals' => true],
                $this->user,
                $range,
            ),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->company->id]),
                $range,
                'KWD',
            ),
        );
    }

    private function amount(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.'.');

        return (string) $metric->decimal();
    }

    private function invoice(int $odooId, string $date, string $total, string $residual): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'name' => 'INV/'.$odooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => $residual === '0.000' ? 'paid' : 'partial',
            'partner_odoo_id' => 501,
            'commercial_partner_odoo_id' => 501,
            'partner_name' => 'Gulf Trading',
            'invoice_date' => $date,
            'date' => $date,
            'invoice_date_due' => $date,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'amount_residual' => $residual,
            'amount_untaxed_signed' => $total,
            'amount_total_signed' => $total,
            'amount_residual_signed' => $residual,
            'synced_at' => now(),
        ]);
    }
}
