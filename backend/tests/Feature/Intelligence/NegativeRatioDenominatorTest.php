<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ValueType;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * A ratio over a negative money denominator is withheld, not divided.
 *
 * The engine guarded a ratio against a *zero* denominator and not against a negative one. A month
 * dominated by reversals debits the income accounts, so net revenue is negative; dividing a
 * negative numerator by it cancels the signs and publishes a plausible percentage with state `ok`.
 * `expense_to_revenue` read −23.81 over an invoiced revenue of −2,100.000.
 *
 * Twenty-two metrics in the registry are ratios and several divide by a signed money figure, so
 * this was never confined to one card. The last case below is the parity guard: it walks the whole
 * registry and asserts that every money-denominated ratio withholds, so a ratio added later cannot
 * be born unguarded.
 *
 * Only money denominators are guarded. A count or a quantity can legitimately be negative — a
 * returned-goods quantity, for instance — without the quotient losing its meaning.
 */
final class NegativeRatioDenominatorTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        // A month dominated by credit notes: 1,000 invoiced against 3,100 credited, so
        // `invoiced_revenue` — which reads the invoice lines and Odoo's own sign, not the ledger —
        // comes to −2,100.000.
        $this->invoiceLine('out_invoice', '1000');
        $this->invoiceLine('out_refund', '3100');

        // 500.000 of operating expense in the same month: a positive numerator over a negative
        // base, which is the shape that cancels.
        $this->entryWithLines(CarbonImmutable::parse('2026-06-10'), [
            ['opex', 'expense', '500', '0'],
            ['bank', 'asset_cash', '0', '500'],
        ]);

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
    }

    #[Test]
    public function a_bi_ratio_over_negative_revenue_is_withheld(): void
    {
        $answer = $this->ask(['invoiced_revenue', 'expense_to_revenue']);

        self::assertSame(
            'unavailable',
            $answer->totals['expense_to_revenue']->jsonSerialize()['state'],
            'A percentage over a negative base was published as a fact.',
        );
        self::assertStringContainsString(
            'negative',
            (string) $answer->totals['expense_to_revenue']->detail,
        );
        self::assertNotSame('-23.81', $answer->totals['expense_to_revenue']->decimal());
    }

    #[Test]
    public function every_money_denominated_ratio_withholds_over_a_negative_base(): void
    {
        $guarded = [];

        foreach (MetricRegistry::all() as $id => $definition) {
            $denominator = $definition->ratio['denominator'] ?? null;

            if ($denominator === null) {
                continue;
            }

            $base = MetricRegistry::all()[$denominator] ?? null;

            if ($base?->valueType !== ValueType::MONEY) {
                continue;
            }

            $guarded[] = $id;
        }

        self::assertNotSame([], $guarded, 'the registry holds no money-denominated ratio, so this test proves nothing');

        // Only the ones whose denominator our fixture actually drives negative can be asserted on;
        // the rest would come back unavailable for want of data and would prove nothing either way.
        $overRevenue = array_values(array_filter(
            $guarded,
            static fn (string $id): bool => (MetricRegistry::all()[$id]->ratio['denominator'] ?? null) === 'invoiced_revenue',
        ));

        self::assertNotSame([], $overRevenue);

        $answer = $this->ask(['invoiced_revenue', ...$overRevenue]);

        foreach ($overRevenue as $id) {
            self::assertSame(
                'unavailable',
                $answer->totals[$id]->jsonSerialize()['state'],
                "{$id} divides by a negative money figure and published a percentage anyway.",
            );
        }
    }

    #[Test]
    public function a_positive_base_still_divides(): void
    {
        // The counterweight: the guard must not swallow the ordinary case. Another 5,000 invoiced
        // puts the denominator back above zero.
        $this->invoiceLine('out_invoice', '5000');

        $answer = $this->ask(['invoiced_revenue', 'expense_to_revenue']);

        self::assertSame('ok', $answer->totals['expense_to_revenue']->jsonSerialize()['state']);
    }

    /** @param  list<string>  $metrics */
    private function ask(array $metrics): QueryResult
    {
        $range = DateRange::of('2026-06-01', '2026-06-30');

        return app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => $metrics, 'limit' => 50], $this->user, $range),
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $range,
                'KWD',
            ),
        );
    }

    private function invoiceLine(string $moveType, string $subtotal): void
    {
        static $odooId = 71000;
        $odooId++;

        $invoice = Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'INV-'.$odooId,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 7100,
            'commercial_partner_odoo_id' => 7100,
            'partner_name' => 'A Customer',
            'invoice_date' => '2026-06-10',
            'date' => '2026-06-10',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $subtotal,
            'amount_tax' => '0',
            'amount_total' => $subtotal,
            'amount_residual' => '0',
            'amount_untaxed_signed' => $subtotal,
            'amount_total_signed' => $subtotal,
            'amount_residual_signed' => '0',
            'synced_at' => now(),
        ]);

        InvoiceItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'A line',
            'quantity' => '10',
            'price_unit' => '1',
            'discount' => '0',
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => 'KWD',
            'move_type' => $moveType,
            'move_state' => 'posted',
            'invoice_date' => '2026-06-10',
            'sign' => $moveType === 'out_refund' ? -1 : 1,
            'synced_at' => now(),
        ]);
    }

    /** @param  list<array{0:string,1:string,2:string,3:string}>  $lines */
    private function entryWithLines(CarbonImmutable $date, array $lines): void
    {
        static $sequence = 9500;
        $sequence++;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$sequence,
            'date' => $date->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $sequence * 100 + $index,
                'company_id' => $this->companyId,
                'move_odoo_id' => $sequence,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => strtoupper($label),
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'income') ? 'income'
                    : (str_starts_with($accountType, 'expense') ? 'expense' : 'asset'),
                'journal_type' => 'general',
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
    }
}
