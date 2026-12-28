<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\RecurringCostReader;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Costs that come again: those the books show by their rhythm, and those of the bills of tools by month. */
final readonly class PaidAgain
{
    public function __construct(private RecurringCostReader $reader, private InsideOneCompany $inside) {}

    /**
     * What the books of a company show at a rhythm, looked at over the next ninety days. Nobody said that it goes on.
     *
     * @return array{series: list<array{name: ?string, account: string, rhythm: array<string, string>, times: int, last: string, amount: Money, latest: Money, varies: bool, due: int}>, missing: ?Metric}
     */
    public function inTheBooks(LegalEntity $company, CarbonImmutable $today): array
    {
        $books = EntityBooks::verifiedCompanies($company);

        if ($books === [] || ($apart = EntityBooks::whyKeptApart($books)) !== null) {
            return ['series' => [], 'missing' => $apart ?? null];
        }

        $told = $this->inside->run($company, fn (): array => $this->reader->schedule(MetricContext::from(app(CompanyContext::class), DateRange::of($today->toDateString(), $today->toDateString()), FigureNow::currencyOf($company)), Horizon::of($today, 90, Grain::MONTH)));

        return ['missing' => $told['total']->isAvailable() ? null : $told['total'], 'series' => array_map(static fn (array $one): array => [
            'name' => $one['partner_name'], 'account' => trim($one['account_code'].' '.$one['account_name']), 'rhythm' => $one['cadence_label'], 'times' => $one['occurrences'], 'last' => $one['last_seen'],
            'amount' => Money::fromDatabase($one['amount'], $one['currency']), 'latest' => Money::fromDatabase($one['last_amount'], $one['currency']), 'varies' => (bool) $one['varies'], 'due' => $one['expected_in_window'],
        ], $told['series'])];
    }

    /**
     * Whether every one of these sources was read over the whole of a month. A month of which some days were never read says
     * less than was paid, and nothing grew by being read.
     *
     * @param  list<Reach>  $reaches  of the costs of the companies
     * @param  list<int>  $sources
     */
    public static function isWhole(array $reaches, array $sources, CarbonImmutable $month): bool
    {
        [$first, $last] = [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];

        return array_all($sources, static fn (int $one): bool => array_any($reaches, static fn (Reach $its): bool => $its->source === $one && $its->from <= $first && $its->to >= $last));
    }

    /**
     * What services billed in the last whole month and in the one before it, by service and currency, the largest first.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<object{legal_entity_id: int, service: string, currency: string, now: ?string, before: ?string, months: int, is_estimate: bool, sources: string}>
     */
    public static function byService(array $companies, CarbonImmutable $today, int $most = 200): array
    {
        $month = $today->startOfMonth();

        return DB::select("select legal_entity_id, service, currency, sum(amount) filter (where on_day >= :last) as now, sum(amount) filter (where on_day < :last2) as before, count(distinct date_trunc('month', on_day)) as months, coalesce(bool_or(is_estimate) filter (where on_day >= :last3), false) as is_estimate, json_agg(distinct connect_source_id) as sources
            from fabric_cost_lines where legal_entity_id = any(:companies::bigint[]) and gone_at is null and kind in ('usage', 'fixed') and on_day >= :first and on_day < :until
            group by 1, 2, 3 having count(distinct date_trunc('month', on_day)) = 2 order by now desc, 1, 2 limit {$most}", [
            'companies' => '{'.implode(',', $companies).'}',
            'last' => $month->subMonth()->toDateString(), 'last2' => $month->subMonth()->toDateString(), 'last3' => $month->subMonth()->toDateString(), 'first' => $month->subMonths(2)->toDateString(), 'until' => $month->toDateString(),
        ]);
    }
}
