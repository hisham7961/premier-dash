<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Quality\Checks\ExpensesOfUnknownKind;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityScope;
use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PostsExpensesOfUnknownKind;
use Tests\TestCase;

/**
 * 5,000 of income, 2,000 for what was sold, 700 of rent and 300 nobody has said the kind of. The 300 are in
 * no figure that names a kind, in every total they belong to, and named beside each figure they could change.
 */
final class ExpensesOfUnknownKindTest extends TestCase
{
    use PostsExpensesOfUnknownKind;
    use RefreshDatabase;

    private const JUNE = 'range=custom&start=2026-06-01&end=2026-06-30';

    private Company $company;

    private Company $other;

    private AccountingAccount $sundries;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->sundries = $this->account($this->company, 1, 'Sundries', null);
        $this->posting($this->company, $this->account($this->company, 2, 'Sales', 'income', 'income'), '2026-06-03', '-5000.000');
        $this->posting($this->company, $this->account($this->company, 3, 'Cost of sales', 'expense_direct_cost'), '2026-06-04', '2000.000');
        $this->posting($this->company, $this->account($this->company, 4, 'Rent', 'expense'), '2026-06-05', '700.000');
        $this->posting($this->company, $this->sundries, '2026-06-10', '300.000');
        $this->reader = $this->userWithEverything([$this->company->id, $this->other->id]);
        $this->actingAs($this->reader);
    }

    #[Test]
    public function every_figure_of_the_books_is_right_and_names_what_it_lacks(): void
    {
        self::assertSame([
            'costOfSales' => ['2000.000', 'estimated', '300.000'],
            'grossProfit' => ['3000.000', 'estimated', '300.000'],
            'operatingExpenses' => ['700.000', 'estimated', '300.000'],
            'operatingProfit' => ['2300.000', 'estimated', '300.000'],
            'unclassifiedExpenses' => ['300.000', 'ok', null],
            'netProfit' => ['2000.000', 'ok', '300.000'],
        ], $this->figures());
    }

    #[Test]
    public function a_kind_that_was_approved_moves_the_amount_and_leaves_the_net_profit(): void
    {
        $this->approvedAs('expense_direct_cost');

        self::assertSame([
            'costOfSales' => ['2300.000', 'ok', null],
            'grossProfit' => ['2700.000', 'ok', null],
            'operatingExpenses' => ['700.000', 'ok', null],
            'operatingProfit' => ['2000.000', 'ok', null],
            'unclassifiedExpenses' => ['0.000', 'ok', null],
            'netProfit' => ['2000.000', 'ok', null],
        ], $this->figures());
    }

    #[Test]
    public function the_dashboard_and_the_reports_say_the_same_operating_profit(): void
    {
        foreach ([null, 'expense', 'expense_direct_cost', 'expense_depreciation'] as $kind) {
            $this->approvedAs($kind);
            $figures = $this->figures();
            $row = $this->getJson('/api/v1/analytics/query?metrics[]=operating_profit&metrics[]=operating_expenses&metrics[]=unclassified_expenses&'.self::JUNE)
                ->assertOk()->json('data.totals') ?? self::fail('no totals');

            foreach (['operatingProfit' => 'operating_profit', 'operatingExpenses' => 'operating_expenses', 'unclassifiedExpenses' => 'unclassified_expenses'] as $here => $there) {
                self::assertSame([$figures[$here][0], $figures[$here][1]], [$row[$there]['value'], $row[$there]['state']], $there.' as '.($kind ?? 'unknown'));
            }
        }
    }

    #[Test]
    public function without_a_known_cost_of_what_was_sold_there_is_no_operating_profit(): void
    {
        DB::table('accounting_entry_lines')->where('account_type', 'expense_direct_cost')->update(['account_type' => null]);
        KpiCacheVersion::bump();

        $figures = $this->figures();
        self::assertSame(['unavailable', 'unavailable'], [$figures['grossProfit'][1], $figures['operatingProfit'][1]]);
        // What is known goes on being said: 2,300 were spent that nobody has said the kind of.
        self::assertSame(['2300.000', '700.000', '2000.000'], [$figures['unclassifiedExpenses'][0], $figures['operatingExpenses'][0], $figures['netProfit'][0]]);
    }

    #[Test]
    public function the_statement_gives_them_a_section_of_their_own_until_their_kind_is_approved(): void
    {
        $answer = $this->getJson('/api/v1/reports/profit_and_loss?per_page=200&'.self::JUNE)->assertOk();
        $said = json_encode($answer->json(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Expenses of a kind not known', $said);
        self::assertStringContainsString('مصروفات غير معروفة الصنف', $said);

        $this->approvedAs('expense');
        $said = json_encode($this->getJson('/api/v1/reports/profit_and_loss?per_page=200&'.self::JUNE)->assertOk()->json(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Expenses of a kind not known', $said);
        self::assertStringContainsString('Sundries', $said);
    }

    #[Test]
    public function the_data_quality_center_says_how_much_for_each_company(): void
    {
        $this->posting($this->other, $this->account($this->other, 5, 'Rent', 'expense'), '2026-06-05', '50.000');
        $found = $this->conditions();

        self::assertCount(1, $found);
        self::assertSame([$this->company->id, '300.000', '3000.000', '10.0', 'KWD', 1, '/finance/account-kinds'], [
            $found[0]['company_id'], $found[0]['evidence']['amount'], $found[0]['evidence']['all_expenses'], $found[0]['evidence']['share_percent'],
            $found[0]['evidence']['currency'], $found[0]['evidence']['postings'], $found[0]['link'],
        ]);

        $this->approvedAs('expense');
        self::assertSame([], $this->conditions());
    }

    #[Test]
    public function a_supposed_change_of_the_expenses_leaves_them_alone_and_takes_them_off(): void
    {
        $data = $this->postJson('/api/v1/analytics/what-if?'.self::JUNE, ['assumptions' => [['lever' => 'operating_expenses', 'change_percent' => 10]]])->assertOk()->json('data');

        self::assertSame(['700.000', '300.000', '2000.000'], array_map(static fn (string $line): string => $data['baseline'][$line]['value'], ['operating_expenses', 'unclassified_expenses', 'net_profit']));
        self::assertSame(['770.000', '300.000', '1930.000'], array_map(static fn (string $line): string => $data['scenario'][$line]['value'], ['operating_expenses', 'unclassified_expenses', 'net_profit']));
    }

    #[Test]
    public function the_postings_behind_the_amount_open(): void
    {
        $rows = $this->getJson('/api/v1/ledger/entry-lines?kind_not_known=1&from=2026-06-01&to=2026-06-30')->assertOk()->json('data');

        self::assertSame([$this->sundries->id], array_values(array_unique(array_map(static fn (array $row): int => $row['account_id'], $rows))));
    }

    /** As the approval leaves it on the postings; `AccountKindsTest` holds the way there. */
    private function approvedAs(?string $kind): void
    {
        DB::table('accounting_entry_lines')->where('accounting_account_id', $this->sundries->id)->update(['classified_kind' => $kind]);
        KpiCacheVersion::bump();
    }

    /** @return array<string, array{?string, string, ?string}> the value, how sure it is, and the amount it names */
    private function figures(): array
    {
        $context = MetricContext::from($this->contextFor($this->reader, [$this->company->id]), DateRange::of('2026-06-01', '2026-06-30'));
        $metrics = app(FinanceMetrics::class);
        $of = static fn (Metric $one): array => [$one->decimal(), $one->state, self::amountIn($one)];

        return [
            'costOfSales' => $of($metrics->costOfSales($context)), 'grossProfit' => $of($metrics->grossProfit($context)),
            'operatingExpenses' => $of($metrics->operatingExpenses($context)), 'operatingProfit' => $of($metrics->operatingProfit($context)),
            'unclassifiedExpenses' => $of($metrics->unclassifiedExpenses($context)), 'netProfit' => $of($metrics->netProfit($context)),
        ];
    }

    private static function amountIn(Metric $one): ?string
    {
        $amount = $one->meta[ExpenseBasis::AMOUNT] ?? null;

        return is_array($amount) ? ($amount['value'] ?? $amount['amount'] ?? null) : $amount;
    }

    /** @return list<array<string, mixed>> */
    private function conditions(): array
    {
        return array_map(static fn (Finding $one): array => $one->jsonSerialize(), array_values(array_filter(
            (new ExpensesOfUnknownKind)->run(QualityScope::of($this->reader, [$this->company->id, $this->other->id])), static fn (Finding $one): bool => $one->state === Finding::CONFIRMED && $one->evidence !== [],
        )));
    }
}
