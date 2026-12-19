<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * A record Odoo no longer has must not be in a money figure.
 *
 * `PresentInOdooScope` says so, and every list and export obeys it. The money figures did not:
 * `MoneyAggregator` unwrapped an Eloquent builder with `getQuery()`, which hands back the
 * underlying query builder *without* running `applyScopes()`, so every global scope on the model
 * was discarded on the way into the aggregation. The row filter the caller wrote by hand
 * survived; the scopes the model carries did not.
 *
 * The consequence was not a rounding: after a reconcile pass marked a 4,000 receivable as gone
 * from Odoo, the receivables card still read 10,000, and an order removed from Odoo stayed in
 * `confirmedOrderValue` while leaving `confirmedOrderCount` — one card reading "7,500.000 KWD
 * across 1 order". The BI engine filters `removed_at` in its own FROM clause and so disagreed
 * with the dashboard about the same month, which is how it was found.
 *
 * Single company, single currency throughout, so no exchange rate is involved and every figure
 * below is exact decimal arithmetic the reader can check by hand.
 */
final class RemovedRowsInMoneyFiguresTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private FinanceMetrics $finance;

    private SalesMetrics $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);

        $this->finance = app(FinanceMetrics::class);
        $this->sales = app(SalesMetrics::class);
    }

    #[Test]
    public function a_removed_ledger_line_leaves_receivables(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        $this->entryWithLines('posted', $date, [
            ['income', 'income', '0', '6000'],
            ['asset', 'asset_receivable', '6000', '0'],
        ]);
        $gone = $this->entryWithLines('posted', $date, [
            ['income', 'income', '0', '4000'],
            ['asset', 'asset_receivable', '4000', '0'],
        ]);

        self::assertSame('10000.000', $this->finance->receivablesAsOf($this->fresh())->money()->toResponseString());

        // Exactly what a reconcile pass writes when Odoo no longer has the row.
        DB::table('accounting_entry_lines')->where('accounting_entry_id', $gone)->update(['removed_at' => now()]);

        self::assertSame(
            '6000.000',
            $this->finance->receivablesAsOf($this->fresh())->money()->toResponseString(),
            'A ledger line Odoo no longer has must leave the receivables figure.',
        );
    }

    #[Test]
    public function a_removed_order_leaves_the_value_the_count_and_agrees_with_the_bi_engine(): void
    {
        $this->order(5000, '5000');
        $this->order(2501, '2500');

        $ctx = $this->fresh();
        self::assertSame('7500.000', $this->sales->confirmedOrderValue($ctx)->money()->toResponseString());
        self::assertSame(2, $this->sales->confirmedOrderCount($ctx)->value);

        DB::table('sales_orders')->where('odoo_id', 2501)->update(['removed_at' => now()]);
        DB::table('sales_order_items')->where('order_odoo_id', 2501)->update(['removed_at' => now()]);

        $value = $this->sales->confirmedOrderValue($this->fresh())->money()->toResponseString();
        $count = $this->sales->confirmedOrderCount($this->fresh())->value;

        self::assertSame('5000.000', $value, 'A removed order must leave confirmedOrderValue.');

        // The count was always right. The point of this pair is that the two must describe the
        // same set of orders — "7,500.000 across 1 order" is the shape of the defect.
        self::assertSame(1, $count);

        $bi = app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => ['revenue'], 'limit' => 50], $this->user, $this->range()),
            $this->fresh(),
        );

        self::assertSame(
            $value,
            $bi->totals['revenue']->money()?->toResponseString(),
            'The dashboard and the BI engine must answer the same question with the same number.',
        );
    }

    #[Test]
    public function a_removed_order_leaves_its_key_in_a_breakdown(): void
    {
        $this->order(6001, '1000', 'Customer A', 501);
        $this->order(6002, '2000', 'Customer B', 502);

        DB::table('sales_orders')->where('odoo_id', 6002)->update(['removed_at' => now()]);

        $rows = app(MoneyAggregator::class)->sumByKey(
            SalesOrder::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->whereIn('company_id', [$this->companyId])
                ->whereIn('state', SalesOrder::ELIGIBLE_STATES),
            'partner_odoo_id',
            'amount_untaxed',
            'currency_code',
            'date_order',
            'KWD',
        );

        self::assertArrayHasKey(501, $rows);
        self::assertSame('1000.000', $rows[501]->money()->toResponseString());
        self::assertArrayNotHasKey(502, $rows, 'A removed order must leave sumByKey, not only sum.');
    }

    #[Test]
    public function the_aggregator_compiles_the_models_global_scopes_into_its_sql(): void
    {
        // The mechanism itself, pinned so the one-word regression cannot come back silently:
        // getQuery() skips applyScopes(), toBase() runs it.
        $query = AccountingEntryLine::query()->where('account_type', 'asset_receivable');

        self::assertStringNotContainsString('removed_at', $query->getQuery()->toSql());
        self::assertStringContainsString('removed_at', $query->toBase()->toSql());
    }

    private function fresh(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            $this->range(),
            'KWD',
        );
    }

    private function range(): DateRange
    {
        return DateRange::of('2026-06-01', '2026-06-30');
    }

    private function order(int $odooId, string $untaxed, string $partner = 'A Customer', int $partnerOdooId = 500): void
    {
        $date = CarbonImmutable::parse('2026-06-15 09:00:00');

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'S-'.$odooId,
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => $partner,
            'date_order' => $date,
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => $untaxed,
            'amount_tax' => '0',
            'amount_total' => $untaxed,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed_company' => $untaxed,
            'amount_total_company' => $untaxed,
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'A line',
            'product_uom_qty' => '1',
            'price_unit' => $untaxed,
            'price_subtotal' => $untaxed,
            'price_total' => $untaxed,
            'price_tax' => '0',
            'currency_code' => 'KWD',
            'order_date' => $date,
        ]);
    }

    /** @param  list<array{0:string,1:string,2:string,3:string,4?:string}>  $lines */
    private function entryWithLines(string $state, CarbonImmutable $date, array $lines, ?int $companyId = null): int
    {
        static $sequence = 8000;
        $sequence++;
        $companyId ??= $this->companyId;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $companyId,
            'name' => 'JE-'.$sequence,
            'date' => $date->toDateString(),
            'state' => $state,
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $sequence * 100 + $index,
                'company_id' => $companyId,
                'move_odoo_id' => $sequence,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => $state,
                'account_code' => strtoupper($label),
                'account_type' => $accountType,
                'internal_group' => $this->groupFor($accountType),
                'journal_type' => $lines[$index][4] ?? 'general',
                'date' => $date->toDateString(),
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Ledger::balance($debit, $credit),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }

        return $entry->id;
    }

    private function groupFor(string $accountType): string
    {
        return match (true) {
            str_starts_with($accountType, 'income') => 'income',
            str_starts_with($accountType, 'expense') => 'expense',
            str_starts_with($accountType, 'asset') => 'asset',
            str_starts_with($accountType, 'liability') => 'liability',
            default => 'equity',
        };
    }
}
