<?php

declare(strict_types=1);

namespace Tests\Feature\Reconciliation;

use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Reconciliation\FinancialMeasure;
use App\Domain\Reconciliation\FinancialReconciler;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\ReconciliationCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The reconciliation verifies the column the figure on screen is made of.
 *
 * §31's purpose is to say whether the owner's figures match Odoo. A measure labelled "Invoiced
 * revenue" that sums the *unsigned* `amount_untaxed` over a population containing credit notes
 * compares 1,000 + 400 = 1,400 on both sides and reports agreement, while `invoiced_total` — the
 * metric that measure declares it covers — is `SUM(amount_untaxed_signed)` = 1,000 - 400 = 600.
 * The owner reads "Odoo 1,400 / Premier 1,400 — agrees" and then opens a finance screen showing
 * 600.
 *
 * The expensive half is not the confusion. Because both sides summed a magnitude, the comparison
 * was blind to the sign of every document it covered: a mirror in which a credit note's inversion
 * had been applied to an invoice reconciled clean. That is the one fault a reconciliation exists
 * to catch, and the second case here is exactly it.
 *
 * Signed totals are denominated in the company's own currency on both sides, so these measures are
 * not grouped by document currency — a signed figure labelled with a document's currency would be
 * a figure stated in a currency it is not in.
 */
final class SignedMeasureTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first] = $this->seedCompanies();
    }

    #[Test]
    public function the_measure_that_names_a_dashboard_metric_reconciles_the_column_that_metric_reads(): void
    {
        // One posted invoice of 1,000.000 + 50.000 tax and one posted credit note of 400.000 +
        // 20.000, as Odoo mirrors them: unsigned magnitudes in the document currency, signed
        // totals in the company's.
        $this->invoice('INV-1', 'out_invoice', '1000.000', '50.000', '1000.000', '1050.000');
        $this->invoice('CN-1', 'out_refund', '400.000', '20.000', '-400.000', '-420.000');

        // Odoo's own read_group over the same posted customer documents.
        $this->reconcile(['account.move' => [[
            'company_id' => [1, 'First Company'],
            'amount_untaxed_signed' => '600',
            'amount_tax_signed' => '30',
            '__count' => 2,
        ]]]);

        $revenue = $this->row(FinancialMeasure::INVOICED_REVENUE);

        self::assertSame(FinancialReconciler::AGREES, $revenue->status);
        self::assertSame('600.000000', $revenue->source_value);
        self::assertSame('600.000000', $revenue->local_value,
            'the mirror side reconciled a magnitude, not the signed figure the dashboard reads');

        // Tax follows the same convention: 50.000 charged less 20.000 credited.
        $tax = $this->row(FinancialMeasure::TAXES);

        self::assertSame(FinancialReconciler::AGREES, $tax->status);
        self::assertSame('30.000000', $tax->source_value);
        self::assertSame('30.000000', $tax->local_value);

        // The claim the Reconciliation Centre makes is about the metrics the measure declares, so
        // the measure that named `invoiced_total` must be the one that reconciled 600.
        $named = array_values(array_filter(
            FinancialMeasure::all(),
            static fn (array $measure): bool => in_array('invoiced_total', $measure['metrics'], true),
        ));

        self::assertCount(1, $named);
        self::assertSame(FinancialMeasure::INVOICED_REVENUE, $named[0]['key']);
        self::assertSame('amount_untaxed_signed', $named[0]['local_column']);
        self::assertSame(
            $revenue->local_value,
            $this->metricValue('invoiced_total'),
            'the measure and the metric it declares did not read the same column',
        );
    }

    #[Test]
    public function a_credit_notes_inversion_applied_to_an_invoice_is_a_disagreement(): void
    {
        // The same two documents, except that the mirror has recorded the invoice with the credit
        // note's sign — the write a mis-applied inversion produces. Every unsigned magnitude is
        // untouched, so a reconciliation of `amount_untaxed` still sums 1,400 on both sides and
        // reports agreement. It is the sign that moved, and the sign is what the owner's figure
        // is made of: the finance screen now reads -1,400 where Odoo holds 600.
        $this->invoice('INV-1', 'out_invoice', '1000.000', '50.000', '-1000.000', '-1050.000');
        $this->invoice('CN-1', 'out_refund', '400.000', '20.000', '-400.000', '-420.000');

        $this->reconcile(['account.move' => [[
            'company_id' => [1, 'First Company'],
            'amount_untaxed_signed' => '600',
            'amount_tax_signed' => '30',
            '__count' => 2,
        ]]]);

        $revenue = $this->row(FinancialMeasure::INVOICED_REVENUE);

        self::assertSame(FinancialReconciler::DIFFERS, $revenue->status,
            'a sign error in the mirror reconciled clean');
        self::assertSame('600.000000', $revenue->source_value);
        self::assertSame('-1400.000000', $revenue->local_value);
        self::assertSame('-2000.000000', $revenue->difference);
    }

    /**
     * A signed measure is read in the company's currency, so the row is not filed under the
     * document's. Filing a company-currency figure under `USD` because the invoice was raised in
     * dollars would be the same defect one layer down.
     */
    #[Test]
    public function a_signed_measure_is_filed_under_the_companys_own_currency(): void
    {
        $this->invoice('INV-USD', 'out_invoice', '1000.000', '50.000', '300.000', '315.000', currency: 'USD');

        $this->reconcile(['account.move' => [[
            'company_id' => [1, 'First Company'],
            'amount_untaxed_signed' => '300',
            'amount_tax_signed' => '15',
            '__count' => 1,
        ]]]);

        self::assertSame('KWD', $this->row(FinancialMeasure::INVOICED_REVENUE)->currency_code);
        self::assertSame(
            0,
            ReconciliationCheck::query()
                ->where('measure', FinancialMeasure::INVOICED_REVENUE)
                ->where('currency_code', 'USD')
                ->count(),
        );
    }

    /**
     * What `invoiced_total` reads from the mirror, through the registry's own expression.
     */
    private function metricValue(string $metric): string
    {
        $expression = MetricRegistry::all()[$metric]->expression;

        $row = DB::table('invoices as f')
            ->where('f.company_id', $this->first->id)
            ->whereNull('f.removed_at')
            ->selectRaw($expression.' as total')
            ->first();

        return number_format((float) $row->total, 6, '.', '');
    }

    private function invoice(
        string $name,
        string $moveType,
        string $untaxed,
        string $tax,
        string $untaxedSigned,
        string $totalSigned,
        string $currency = 'KWD',
    ): void {
        DB::table('invoices')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $this->first->id,
            'name' => $name,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-02-10',
            'date' => '2026-02-10',
            'currency_code' => $currency,
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => bcadd($untaxed, $tax, 3),
            'amount_residual' => bcadd($untaxed, $tax, 3),
            'amount_untaxed_signed' => $untaxedSigned,
            'amount_total_signed' => $totalSigned,
            'amount_residual_signed' => $totalSigned,
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param  array<string, list<array<string, mixed>>>  $groups */
    private function reconcile(array $groups): void
    {
        $run = FinancialReconciler::plan($this->connection, null, '2026-02-01', '2026-02-28');
        $reconciler = new FinancialReconciler(new AggregateOnlyOdoo($groups), $this->connection);

        do {
            $result = $reconciler->pass($run->fresh(), 100);
        } while (! $result['complete']);
    }

    private function row(string $measure): ReconciliationCheck
    {
        return ReconciliationCheck::query()
            ->where('measure', $measure)
            ->where('company_id', $this->first->id)
            ->where('period_start', '2026-02-01')
            ->firstOrFail();
    }
}

/** An Odoo that answers read_group and nothing else, and has no write path at all. */
final class AggregateOnlyOdoo implements OdooProvider
{
    /** @param  array<string, list<array<string, mixed>>>  $groups */
    public function __construct(private readonly array $groups) {}

    public function name(): string
    {
        return 'aggregate-only';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        return ['ok' => true];
    }

    public function version(): array
    {
        return ['server_serie' => '19.0'];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return [];
    }

    public function searchRead(string $model, array $domain, array $fields, int $offset = 0, int $limit = 200, array $options = []): OdooPage
    {
        throw new \LogicException('the financial reconciliation reads aggregates, never records');
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        throw new \LogicException('the financial reconciliation counts nothing');
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        throw new \LogicException('the financial reconciliation reads aggregates, never records');
    }

    public function readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array
    {
        return $this->groups[$model] ?? [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return true;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}
