<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Business\ExpenseKinds\KindsApplied;
use App\Domain\Business\ExpenseKinds\KindsSaid;
use App\Domain\Consolidation\Working\Part;
use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunPart;
use App\Models\ConsolidationStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * What a report of a group states of itself: a gross profit only where there is one, the way back from
 * an amount to the entries it was added up from, and how old a rate is.
 */
final class ConsolidationStatedTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    private const BASE = '/api/v1/finance/consolidation';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- gross profit

    /** With a cost of nought every dinar sold would read as profit. */
    #[Test]
    public function there_is_no_gross_profit_where_no_cost_of_sales_was_entered(): void
    {
        $this->approveTheBasis();
        $alone = $this->report(ConsolidationRun::COMBINED, reach: ConsolidationRun::ONE_COMPANY, ids: [(int) $this->head->id]);
        $this->assertTotals(['income' => '700', 'gross_profit' => 'none', 'expenses' => '200', 'result' => '500'], $alone);

        $run = $this->report();
        $this->assertTotals(['income' => '849.2', 'gross_profit' => 'none', 'result' => '617.2'], $run);
        self::assertSame(['no_cost_basis'], array_column($run->totals['gross_profit']['all']['missing'], 'code'));
        self::assertTrue($run->is_reconciled);

        $said = $this->read($run);
        $gross = collect($said->json('data.totals'))->firstWhere('what.code', 'gross_profit')['all'];
        self::assertSame(['unavailable', null, 'No cost of sales was entered in these books in this period, so there is no gross profit to state.'], [$gross['state'], $gross['value'], $gross['detail']]);
    }

    /** 50 of cost against sales of 700 and of 24.6. The 37.04 of the company that is only influenced is a result, and no sale of the group. */
    #[Test]
    public function a_result_of_a_company_taken_in_as_one_line_is_no_part_of_it(): void
    {
        $this->booked($this->headBooks, '2026-03-10', ['expense_direct_cost', 'Goods sold'], ['asset_cash', 'Bank'], '50');
        $this->approveTheBasis([], $this->influenced());
        $run = $this->report();

        $this->assertTotals(['income' => '761.64', 'gross_profit' => '674.6', 'result' => '511.64'], $run);
        self::assertTrue($run->is_reconciled);
        // Its costs are in its result. Only the third is said to have entered none.
        self::assertSame((string) $this->riyals->id, collect($run->coverage['notes'])->firstWhere('code', 'no_cost_of_sales_there')['with']['companies']);
    }

    /** Of 200 spent by the first and 60 more, nobody has said what the 60 were for: they are in the result, and under no kind. */
    #[Test]
    public function an_expense_of_a_kind_nobody_said_stands_on_a_line_of_its_own_and_is_named(): void
    {
        $this->booked($this->headBooks, '2026-03-10', ['expense_direct_cost', 'Goods sold'], ['asset_cash', 'Bank'], '50');
        $this->booked($this->headBooks, '2026-03-12', ['expense', 'Sundries'], ['asset_cash', 'Bank'], '60');
        AccountingEntryLine::query()->withoutGlobalScopes()->where('account_type', 'expense')->where('debit', '60')->update(['account_type' => null]);
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $run = $this->report(ConsolidationRun::COMBINED, reach: ConsolidationRun::ONE_COMPANY, ids: [(int) $this->head->id]);

        $this->assertTotals(['income' => '700', 'gross_profit' => '650', 'expenses' => '260', 'result' => '390'], $run);
        self::assertSame(['60.000', 'Expenses of a kind not known', 'مصروفات غير معروفة الصنف'], [
            bcadd((string) $this->lineOf($run, 'type:kind_not_known')?->amount, '0', 3), $this->lineOf($run, 'type:kind_not_known')?->label, $this->lineOf($run, 'type:kind_not_known')?->label_ar,
        ]);
        self::assertSame((string) $this->head->id, collect($run->coverage['notes'])->firstWhere('code', 'expenses_of_unknown_kind_there')['with']['companies']);

        // Said and approved here, it is one of the everyday expenses and no note is left.
        AccountingEntryLine::query()->withoutGlobalScopes()->whereNull('account_type')->where('debit', '60')->update(['classified_kind' => 'expense']);
        $after = $this->report(ConsolidationRun::COMBINED, reach: ConsolidationRun::ONE_COMPANY, ids: [(int) $this->head->id]);
        $this->assertTotals(['gross_profit' => '650', 'expenses' => '260', 'result' => '390'], $after);
        self::assertNull($this->lineOf($after, 'type:kind_not_known'));
        self::assertNotContains('expenses_of_unknown_kind_there', array_column($after->coverage['notes'], 'code'));
    }

    /**
     * The first sold 700 at a cost of 50, and the second 124.6 at a cost of 32. The third entered no cost
     * for what it sold, and nobody can tell from its books whether it had one.
     */
    #[Test]
    public function a_company_that_entered_no_cost_of_sales_beside_others_that_did_is_named(): void
    {
        $this->booked($this->headBooks, '2026-03-10', ['expense_direct_cost', 'Goods sold'], ['asset_cash', 'Bank'], '50');
        $this->booked($this->dollarBooks, '2026-02-20', ['expense_direct_cost', 'Goods sold'], ['asset_cash', 'Bank'], '100');
        $this->approveTheBasis();
        $run = $this->report();

        $this->assertTotals(['income' => '849.2', 'gross_profit' => '767.2', 'result' => '535.2'], $run);
        self::assertContains(
            "No cost of sales was entered in the books of {$this->riyals->displayName()} in this period, so all the income there counts as gross profit here. If there was a cost, the gross profit is lower.",
            $this->noted($run),
        );

        // Alone the first has a cost of its own, and there is nobody to name.
        $alone = $this->report(ConsolidationRun::COMBINED, reach: ConsolidationRun::ONE_COMPANY, ids: [(int) $this->head->id]);
        $this->assertTotals(['income' => '700', 'gross_profit' => '650', 'result' => '450'], $alone);
        self::assertNotContains('no_cost_of_sales_there', array_column($alone->coverage['notes'], 'code'));
    }

    /**
     * Goods for 62 dinars, bought for stock at 200 dollars, which is 64 on the day. Taking the dealing out
     * lessens a cost that nobody has entered, by a line of the report's own. That is no cost of sales.
     */
    #[Test]
    public function goods_bought_inside_the_group_for_stock_are_no_cost_of_sales(): void
    {
        $this->headBooks->invoice('INV/2026/0007', '2026-02-10', ['untaxed' => '62', 'partner' => $this->headBooks->partner('Beta Second Company'), 'product' => $this->headBooks->product('Fixture goods')]);
        $this->dollarBooks->bill('BILL/2026/0007', '2026-02-12', [
            'untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0007',
            'account' => $this->dollarBooks->account('asset_current', 'Stock'), 'product' => $this->dollarBooks->product('Fixture goods'),
        ]);
        $this->approveTheBasis();
        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        $run = $this->report();

        self::assertSame('-64', $this->plain($this->lineOf($run, 'own:goods_bought_inside')->amount));
        // The 62 the first earned on it stay in the result, because the goods are still there, and the report says that they may be.
        $this->assertTotals(['income' => '849.2', 'gross_profit' => 'none', 'result' => '679.2'], $run);
        self::assertContains('stock_may_hold_a_profit', array_column($run->coverage['notes'], 'code'));
        self::assertTrue($run->is_reconciled);
    }

    // -------------------------------------------------------------- back to the entries

    /**
     * 90 were sold on 20 December, before the period. The second company is taken in as one line, by 40 of
     * every hundred, and the share of the third went up on 10 March.
     */
    #[Test]
    public function every_amount_that_comes_from_accounts_leads_to_exactly_their_entries(): void
    {
        $this->booked($this->headBooks, '2025-12-20', ['asset_cash', 'Bank'], ['income', 'Sales'], '90');
        $this->booked($this->riyalBooks, '2026-03-20', ['expense', 'Rent'], ['asset_cash', 'Bank'], '100');
        $this->approveTheBasis([], $this->influenced());
        $this->approved(ConsolidationStructure::class, ['effective_from' => '2026-03-10'] + $this->structure($this->influenced() + [$this->riyals->id => ['ownership' => '75']]));
        $run = $this->report();
        self::assertTrue($run->is_reconciled);

        $earlier = $this->partOf($run, 'own:earlier_results');
        $behind = $this->behind($run, $earlier)->assertOk()->assertJsonPath('meta.agrees', true)->assertJsonPath('meta.net.value', '90.000')
            ->assertJsonPath('meta.from', null)->assertJsonPath('meta.to', '2025-12-31')->assertJsonPath('meta.total', 1);
        self::assertSame(['2025-12-20'], array_column($behind->json('data'), 'on'));

        // 1300 dollars of bank, 1000 of capital, 400 sold and 100 paid for rent, each by 40 of every hundred.
        $this->assertAmounts(['158.6'], $this->amounts($run, 'own:share_of_net_worth'));
        $this->assertAmounts(['120'], $this->amounts($run, 'own:share_of_equity'));
        $this->assertAmounts(['-12.8', '49.84'], $this->amounts($run, 'own:share_of_result'));

        // On record are the days of each part, and behind each are the entries of those days and no others.
        self::assertSame(['50 until 2026-03-09', '75 until 2026-03-31'], $this->theThird($run));
        $opened = $this->openAll($run);
        self::assertSame(['account', 'earlier_result', 'share_of_net_worth'], array_values(array_unique($opened)));

        // A report from before did not keep the days. They follow from the period.
        DB::table('consolidation_run_parts')->where('consolidation_run_id', $run->id)->where('company_id', '<>', $this->riyals->id)->update(['counted_from' => null, 'counted_to' => null]);
        self::assertCount(count($opened), $this->openAll($run));
        $this->behind($run, $earlier)->assertOk()->assertJsonPath('meta.to', '2025-12-31')->assertJsonPath('meta.agrees', true);

        // What translating did is worked out from other amounts, and the answer says that.
        $this->behind($run, $this->partOf($run, 'own:translation'))->assertUnprocessable()->assertJsonPath('problems', ['part_has_no_entries']);
    }

    /** The kind of an expense that Odoo says none of may be approved here, and another one later. */
    #[Test]
    public function the_entries_of_an_older_report_are_found_by_the_kind_their_account_had_then(): void
    {
        $this->booked($this->headBooks, '2026-03-20', ['expense', 'Rent'], ['asset_cash', 'Bank'], '100');
        $line = AccountingEntryLine::query()->withoutGlobalScopes()->where('company_id', $this->head->id)->where('date', '2026-03-20')->where('debit', '>', 0)->firstOrFail();
        $account = AccountingAccount::query()->withoutGlobalScopes()->where('odoo_connection_id', $line->odoo_connection_id)->where('odoo_id', $line->account_odoo_id)->firstOrFail();
        DB::table('accounting_accounts')->where('id', $account->id)->update(['account_type' => null, 'internal_group' => 'expense']);
        DB::table('accounting_entry_lines')->where('account_odoo_id', $account->odoo_id)->where('odoo_connection_id', $account->odoo_connection_id)
            ->update(['account_type' => null, 'internal_group' => 'expense', 'accounting_account_id' => $account->id]);
        $this->saidToBe('expense', $account);

        $this->travel(1)->minutes();
        $this->approveTheBasis();
        $run = $this->report();
        $part = ConsolidationRunPart::query()->where('consolidation_run_id', $run->id)->where('company_id', $this->head->id)->where('account_odoo_id', $account->odoo_id)->firstOrFail();
        self::assertSame('expense', $part->account_type);
        $this->behind($run, $part)->assertOk()->assertJsonPath('meta.agrees', true);

        $this->travel(1)->minutes();
        foreach (['expense_depreciation', 'not_known'] as $later) {
            $this->saidToBe($later, $account);
            self::assertSame($later === 'not_known' ? null : $later, $line->refresh()->classified_kind);
            $this->behind($run, $part)->assertOk()->assertJsonPath('meta.agrees', true)->assertJsonPath('meta.net.value', '300.000')->assertJsonPath('meta.total', 2);
        }
    }

    // -------------------------------------------------------------- the day of a rate

    /** The last rate of the dollar is of 1 March. It holds until the next one, and the report says which day it is of. */
    #[Test]
    public function a_rate_that_was_given_before_the_last_day_says_so(): void
    {
        $this->approveTheBasis();
        $run = $this->report();
        $rates = collect($this->read($run)->json('data.rates'))->where('company.id', $this->dollars->id)->mapWithKeys(static fn (array $one): array => [$one['period'] => $one['given_on']])->all();

        self::assertSame(['2025-12-15' => '2025-12-15', '2026-01' => '2026-01-01', '2026-02' => '2026-02-01', '2026-03-31' => '2026-03-01'], collect($rates)->sortKeys()->all());
        self::assertContains('No rate of 31 March 2026 is on record to turn USD into KWD. The last one before it was used, of 1 March 2026.', $this->noted($run));

        $this->dollarBooks->rate('KWD', '2026-03-31', '0.305');
        self::assertSame(['No rate of 31 March 2026 is on record to turn SAR into KWD. The last one before it was used, of 1 March 2026.'], array_values(array_filter(
            $this->noted($this->report()), static fn (string $one): bool => str_starts_with($one, 'No rate of'),
        )));
    }

    // -------------------------------------------------------------- helpers

    private function saidToBe(string $kind, AccountingAccount $account): void
    {
        $said = app(KindsSaid::class);
        $said->stands($said->propose((int) $this->head->id, (int) $account->id, $kind, '2026-01-01', null, 'What the papers say', null, $this->preparer), $this->preparer);
        app(KindsApplied::class)->to((int) $this->head->id);
    }

    /** @return array<int, array<string, mixed>> */
    private function influenced(): array
    {
        return [$this->dollars->id => ['ownership' => '40', 'control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EQUITY]];
    }

    private function read(ConsolidationRun $run): TestResponse
    {
        return $this->actingAs($this->preparer)->getJson(self::BASE.'/groups/'.$this->group->id.'/reports/'.$run->id)->assertOk();
    }

    private function behind(ConsolidationRun $run, ConsolidationRunPart $part): TestResponse
    {
        return $this->actingAs($this->preparer)->getJson(self::BASE.'/groups/'.$this->group->id.'/reports/'.$run->id.'/parts/'.$part->id.'/entries');
    }

    private function partOf(ConsolidationRun $run, string $key): ConsolidationRunPart
    {
        return $this->lineOf($run, $key)->madeOf->sortBy('company_id')->first();
    }

    /** @return list<string> the smallest first */
    private function amounts(ConsolidationRun $run, string $key): array
    {
        return $this->lineOf($run, $key)->madeOf->pluck('amount')->sort(SORT_NUMERIC)->values()->all();
    }

    /** @return list<string> the share of each result of the third company, and the last of its days */
    private function theThird(ConsolidationRun $run): array
    {
        return $run->lines->whereIn('section', ['income', 'expenses'])->flatMap->madeOf->where('company_id', $this->riyals->id)
            ->map(fn (ConsolidationRunPart $part): string => $this->plain($part->share).' until '.$part->counted_to->toDateString())->sort()->values()->all();
    }

    /** @return list<string> the kind of every part that can be opened, each of which came to what it says */
    private function openAll(ConsolidationRun $run): array
    {
        $kinds = [];

        foreach ($run->lines->flatMap->madeOf->where('side', ConsolidationRunPart::COMPANIES)->whereNotNull('account_odoo_id') as $part) {
            $this->behind($run, $part)->assertOk()->assertJsonPath('meta.agrees', true);
            $kinds[] = $part->kind;
        }

        sort($kinds);

        return $kinds;
    }
}
