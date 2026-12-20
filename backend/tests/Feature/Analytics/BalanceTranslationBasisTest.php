<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Analytics\Support\DateRange;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\CurrencyRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * A balance is converted once, at the closing rate. A flow is converted entry by entry.
 *
 * The difference decides whether a figure is the balance at a date or an artefact of when the
 * money moved. `cashPosition()` passed the per-line `date` column as its conversion date, so an
 * account whose money went in at one rate and out at another reported a balance it never had: the
 * fixture below puts 1,000 in on 31 May at 12.0 and takes 1,000 out on 1 June at 12.5, and the
 * account — which is empty — read as −500.00.
 *
 * The flow figures beside it must not move. A flow genuinely is the sum of things that happened on
 * different days at different rates, so converting it entry by entry is not a defect but the
 * definition, and the second test here is what stops a later tidy-up from "fixing" them too.
 *
 * `receivablesAsOf`, `payablesAsOf` and the ageing buckets are balances as well, and they are
 * deliberately left on the per-entry rate: that is the basis their own published formula states.
 * Changing what a receivable means is the owner's decision, not a correction, and the review
 * recorded it as a basis question rather than a defect.
 */
final class BalanceTranslationBasisTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private FinanceMetrics $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        // The books are in KWD; the reader asks for SAR. One rate on each side of the step.
        $this->rate('SAR', '2026-05-31', '12.0');
        $this->rate('SAR', '2026-06-01', '12.5');

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->finance = app(FinanceMetrics::class);
    }

    #[Test]
    public function a_balance_is_stated_at_the_as_of_rate(): void
    {
        // 1,000 in, then 1,000 out. The account holds nothing.
        $this->entry('2026-05-31', [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['equity', 'equity', '0', '1000', 'general'],
        ]);
        $this->entry('2026-06-01', [
            ['bank', 'asset_cash', '0', '1000', 'bank'],
            ['equity', 'equity', '1000', '0', 'general'],
        ]);

        $cash = $this->finance->cashPosition($this->context('2026-06-01', '2026-06-30'));

        self::assertSame(
            '0.00',
            $cash->money()?->toResponseString(),
            'An empty account must read as empty, whatever the rate did between the two movements.',
        );
    }

    #[Test]
    public function the_flow_figures_are_still_converted_entry_by_entry(): void
    {
        // The same two days, but as revenue rather than as a balance: 1,000 earned on each. A flow
        // is the sum of what happened, so the two legs are priced at their own rates and the total
        // is 12,000 + 12,500 = 24,500 SAR — not 2,000 at one rate.
        $this->entry('2026-05-31', [
            ['income', 'income', '0', '1000', 'sale'],
            ['asset', 'asset_receivable', '1000', '0', 'general'],
        ]);
        $this->entry('2026-06-01', [
            ['income', 'income', '0', '1000', 'sale'],
            ['asset', 'asset_receivable', '1000', '0', 'general'],
        ]);

        $revenue = $this->finance->ledgerRevenue($this->context('2026-05-01', '2026-06-30'));

        self::assertSame(
            '24500.00',
            $revenue->money()?->toResponseString(),
            'A flow converted at one closing rate would read 25,000.00 and would be wrong.',
        );
    }

    #[Test]
    public function the_dictionary_and_the_specification_agree_about_the_cash_basis(): void
    {
        // The defect was visible as a contradiction between two documents the owner can read: the
        // specification said the closing rate, the KPI dictionary said each entry's date, and the
        // code followed the dictionary. This asserts they agree now.
        $definition = KpiDefinitions::all()['cash_position'];

        self::assertStringContainsString('selected date', $definition['currency']);
        self::assertStringNotContainsString('each entry', $definition['currency']);

        $specification = (string) file_get_contents(__DIR__.'/../../../../docs/KPI_DEFINITIONS.md');

        self::assertStringContainsString('fx(balance, cur, R, as_of)', $specification);
    }

    private function context(string $from, string $to): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            DateRange::of($from, $to),
            'SAR',
        );
    }

    private function rate(string $code, string $date, string $rate): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $code,
            'company_id' => null,
            'base_currency_code' => 'KWD',
            'rate_date' => $date,
            'rate' => $rate,
            'inverse_rate' => bcdiv('1', $rate, 12),
            'source' => 'odoo',
            'synced_at' => now(),
        ]);
    }

    /** @param  list<array{0:string,1:string,2:string,3:string,4:string}>  $lines */
    private function entry(string $date, array $lines): void
    {
        static $sequence = 6600;
        $sequence++;

        $on = CarbonImmutable::parse($date);

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$sequence,
            'date' => $on->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit, $journal]) {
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
                'internal_group' => match (true) {
                    str_starts_with($accountType, 'income') => 'income',
                    str_starts_with($accountType, 'expense') => 'expense',
                    str_starts_with($accountType, 'asset') => 'asset',
                    str_starts_with($accountType, 'liability') => 'liability',
                    default => 'equity',
                },
                'journal_type' => $journal,
                'date' => $on->toDateString(),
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
