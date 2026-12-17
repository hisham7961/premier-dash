<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §26's capital-versus-operating distinction, and the reason it is not a third expense figure.
 *
 * Capital expenditure is not in the expense figure at all: Odoo books the purchase of an asset to a
 * fixed-asset account, which is `internal_group = 'asset'` and therefore outside
 * `FactSource::OPERATING_EXPENSE_LINES` entirely. What reaches the expense figure is the
 * depreciation of it, spread over the asset's life, and Odoo gives that an account type of its own.
 *
 * So the distinction worth drawing is the one an owner asks for when they ask what running the
 * business cost: depreciation is a real expense and not a payment, and a month carrying a large one
 * did not spend that money in it. The test that matters here is the third: both halves have to add
 * back to the whole, or a reader checking all three finds a shortfall and nothing to blame it on.
 */
final class DepreciationSplitTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $rent = $this->account(7100, '6100', 'Rent', 'expense');
        $depreciation = $this->account(7900, '6900', 'Depreciation of equipment', 'expense_depreciation');
        $equipment = $this->account(1500, '1500', 'Equipment', 'asset_fixed', group: 'asset');

        $this->entry(9001, $rent, debit: '1200.000');
        $this->entry(9002, $depreciation, debit: '800.000');

        // The capital expenditure itself: 9,000 of equipment bought this month. It is an asset, not
        // an expense, and no figure in this file should see it.
        $this->entry(9003, $equipment, debit: '9000.000');

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->engine = app(QueryEngine::class);
    }

    #[Test]
    public function depreciation_is_read_off_odoos_own_account_type(): void
    {
        $result = $this->ask(['depreciation_expense']);

        self::assertSame('800.000', $this->money($result->totals['depreciation_expense']));
    }

    #[Test]
    public function the_cash_figure_is_the_expenses_that_were_not_depreciation(): void
    {
        $result = $this->ask(['cash_operating_expenses']);

        self::assertSame('1200.000', $this->money($result->totals['cash_operating_expenses']));
    }

    #[Test]
    public function the_two_halves_add_back_to_operating_expenses(): void
    {
        // The property the split exists to preserve. A reader who looks at all three must find them
        // consistent; a third opinion about expenses is worse than no third figure.
        $result = $this->ask(['operating_expenses', 'depreciation_expense', 'cash_operating_expenses']);

        $whole = BigDecimal::of($this->money($result->totals['operating_expenses']));
        $halves = BigDecimal::of($this->money($result->totals['depreciation_expense']))
            ->plus($this->money($result->totals['cash_operating_expenses']));

        self::assertTrue($whole->isEqualTo($halves), "{$whole} is not {$halves}");
        self::assertSame('2000.000', (string) $whole->toScale(3));
    }

    #[Test]
    public function a_line_whose_account_type_odoo_has_not_told_us_is_in_none_of_the_three(): void
    {
        /*
         * Not the answer this test was written expecting, and the real one is better recorded than
         * assumed.
         *
         * `accounting_entry_lines.account_type` is nullable: it is denormalised from the chart by
         * `AccountingEntryLineMapper` and backfilled by `PostSyncPasses`, so a line posted to an
         * account the mirror has not reached yet carries null until the next pass. Such a line
         * never reaches any metric on this source, because the source's own cost-of-revenue
         * exclusion is `whereNotIn('f.account_type', COGS_TYPES)` and `NOT IN` over a null is
         * unknown. That is the §18 decision — the source is a clause-for-clause copy of the query
         * the dashboard runs, and the dashboard behaves the same way — so the three figures stay
         * consistent with each other and with the dashboard, and all three are short of the book by
         * the same rows.
         *
         * Pinned here so that making that filter null-safe is a deliberate act with a failing test
         * in front of it, rather than something a later edit does to the dashboard's headline
         * figure by accident.
         */
        $orphan = $this->account(7200, '6200', 'Utilities', 'expense');
        $this->entry(9004, $orphan, debit: '300.000');

        AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('odoo_id', 9004)
            ->update(['account_type' => null]);

        $result = $this->ask(['operating_expenses', 'depreciation_expense', 'cash_operating_expenses']);

        self::assertSame('2000.000', $this->money($result->totals['operating_expenses']));
        self::assertSame('1200.000', $this->money($result->totals['cash_operating_expenses']));
        self::assertSame('800.000', $this->money($result->totals['depreciation_expense']));
    }

    #[Test]
    public function the_equipment_itself_is_in_none_of_them(): void
    {
        // §26 asks that capital expenditure be distinguished from operating expense, and this is
        // what that distinction actually looks like in Odoo: the 9,000 of equipment is an asset and
        // never enters the expense source at all. There is nothing to subtract.
        $result = $this->ask(['operating_expenses', 'expense_entry_count']);

        self::assertSame('2000.000', $this->money($result->totals['operating_expenses']));
        self::assertSame('2', (string) $result->totals['expense_entry_count']->value);
    }

    #[Test]
    public function the_expense_ratio_needs_both_sides_permissions(): void
    {
        // `readableBy()` checks a derived figure's components, so a reader holding expenses but not
        // the invoice figures is not offered a ratio built on both. Without that they would be
        // offered it and told 403 when they asked.
        $expensesOnly = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW_EXPENSES],
            [$this->companyId],
        );

        self::assertArrayNotHasKey('expense_to_revenue', MetricRegistry::permitted($expensesOnly));
        self::assertArrayHasKey('expense_to_revenue', MetricRegistry::permitted($this->user));
    }

    #[Test]
    public function the_ratio_is_unavailable_rather_than_nought_when_nothing_was_invoiced(): void
    {
        // §58 forbids the fabricated zero, and a zero here would read as "expenses were nothing
        // next to revenue" when what happened is that there was no revenue to compare them to.
        $result = $this->ask(['expense_to_revenue']);
        $ratio = $result->totals['expense_to_revenue'];

        self::assertFalse($ratio->isAvailable());
        self::assertNotNull($ratio->reason);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    private function money(Metric $metric): string
    {
        self::assertTrue($metric->isAvailable(), 'Expected a figure, got '.$metric->state.' ('.($metric->reason ?? '').').');

        return (string) $metric->money()?->toResponseString();
    }

    private function ask(array $metrics): QueryResult
    {
        $range = DateRange::of('2026-06-01', '2026-06-30');

        $query = AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => [],
            'limit' => 20,
            'tax' => TaxPresentation::EXCLUDING,
        ], $this->user, $range);

        return $this->engine->run(
            $query,
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                $range,
                'KWD',
            ),
        );
    }

    private function account(int $odooId, string $code, string $name, string $type, string $group = 'expense'): AccountingAccount
    {
        return AccountingAccount::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'internal_group' => $group,
            'reconcile' => false,
            'deprecated' => false,
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);
    }

    private function entry(int $odooId, AccountingAccount $account, string $debit = '0', string $credit = '0'): void
    {
        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'move_odoo_id' => $odooId,
            'move_name' => 'JE/'.$odooId,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'accounting_account_id' => $account->id,
            'account_odoo_id' => $account->odoo_id,
            'account_code' => $account->code,
            'account_type' => $account->account_type,
            'internal_group' => $account->internal_group,
            'journal_type' => 'general',
            'date' => '2026-06-10',
            'name' => $account->name,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => (string) BigDecimal::of($debit)->minus($credit)->toScale(3),
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_residual' => '0',
            'reconciled' => false,
            'synced_at' => now(),
        ]);
    }
}
