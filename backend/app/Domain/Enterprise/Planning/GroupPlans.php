<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Consolidation\Working\Sections;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\ConsolidationRun;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The plan of a group: the budgets of its companies for the same figure, and so on the same basis and with tax alike, added
 * at rates that are named. What the companies have with each other is taken from a report of the group that was worked out for
 * the same books and days, and else is said to be unknown.
 */
final readonly class GroupPlans
{
    private const SECTIONS = ['operating_expenses' => Sections::EXPENSES, 'cash_operating_expenses' => Sections::EXPENSES, 'depreciation_expense' => Sections::EXPENSES, 'ledger_revenue' => Sections::INCOME];

    public function __construct(private CurrencyConverter $rates) {}

    /**
     * @param  list<PlanLine>  $lines
     * @return list<GroupPlan> one for each figure that several companies planned as a whole over the same days
     */
    public function of(array $lines, string $currency, bool $mayReadTheGroup): array
    {
        return array_values(array_map(fn (array $its): GroupPlan => $this->sum($its[0]->plan->subject->measure, $its, $currency, $mayReadTheGroup), array_filter(self::bySpan($lines), self::isOfSeveral(...))));
    }

    /**
     * What several companies planned and what is in no sum, because no other company planned it over the same days: a year
     * beside a month would come to a difference that is only one of time.
     *
     * @param  list<PlanLine>  $lines
     * @return array<string, int> how many budgets, by the figure
     */
    public static function overOtherDays(array $lines): array
    {
        $alone = [];

        foreach (array_filter(self::bySpan($lines), static fn (array $its): bool => ! self::isOfSeveral($its)) as $its) {
            $measure = $its[0]->plan->subject->measure;
            $alone[$measure] = ($alone[$measure] ?? 0) + count($its);
        }

        return array_filter($alone, static fn (string $measure): bool => self::isOfSeveral(array_values(array_filter($lines, static fn (PlanLine $one): bool => self::isAdded($one) && $one->plan->subject->measure === $measure))), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  list<PlanLine>  $lines
     * @return array<string, non-empty-list<PlanLine>> what may be added: one figure over the same days
     */
    private static function bySpan(array $lines): array
    {
        $by = [];

        foreach ($lines as $one) {
            self::isAdded($one) && $by[implode(' ', [$one->plan->subject->measure, $one->from(), $one->until()])][] = $one;
        }

        return $by;
    }

    private static function isAdded(PlanLine $one): bool
    {
        return $one->plan->subject->scope === BudgetScope::COMPANY && ! $one->plan->isBeside;
    }

    /** @param  list<PlanLine>  $lines */
    private static function isOfSeveral(array $lines): bool
    {
        return count(array_unique(array_column($lines, 'company'))) > 1;
    }

    /** @param  non-empty-list<PlanLine>  $lines */
    private function sum(string $measure, array $lines, string $currency, bool $mayReadTheGroup): GroupPlan
    {
        $rates = [];
        $told = ['planned' => [], 'actual' => [], 'committed' => []];

        // One table of rates for all of them. A company without books has none of its own.
        $book = array_merge(...array_values(NamedCompanies::of(array_values(array_unique(array_column($lines, 'company'))))->map(static fn (LegalEntity $one): array => EntityBooks::verifiedCompanies($one))->all()))[0] ?? null;

        foreach ($lines as $line) {
            // The first day of the plan, for the plan and for what happened: a rate that moved is no difference between the two.
            $on = $line->from();
            $rate = $this->rate($line->plan->currency, $currency, $on, $book);
            $rate === null || $line->plan->currency === $currency || $rates[$line->plan->currency.$on] = ['from' => $line->plan->currency, 'to' => $currency, 'rate' => (string) $rate->strippedOfTrailingZeros(), 'on' => $on];

            foreach ($told as $key => $_) {
                $told[$key][] = self::at($line->{$key}, $rate, $currency);
            }
        }

        return new GroupPlan($measure, $lines, Pooled::sum($told['planned']), Pooled::sum($told['actual']), Pooled::sum($told['committed']), array_values($rates), $mayReadTheGroup ? self::between($measure, $lines, $currency) : self::unknown());
    }

    private function rate(string $from, string $to, string $on, ?int $book): ?BigDecimal
    {
        try {
            return $from === $to ? BigDecimal::one() : $this->rates->convert(Money::of('1', $from), $to, CarbonImmutable::parse($on), $book)->amount;
        } catch (MissingExchangeRateException) {
            return null;
        }
    }

    private static function at(Metric $one, ?BigDecimal $rate, string $currency): Metric
    {
        return match (true) {
            ! $one->isAvailable() => $one,
            $rate === null => Metric::missing(Unavailable::MISSING_EXCHANGE_RATE, 'There is no rate for this currency on the first day of the plan.', 'لا يوجد سعر صرف لهذه العملة في أول يوم من الخطة.'),
            default => Metric::ok(Money::of($one->money()->amount->multipliedBy($rate), $currency))->asSureAs($one),
        };
    }

    /** @param  non-empty-list<PlanLine>  $lines */
    private static function between(string $measure, array $lines, string $currency): Metric
    {
        $section = self::SECTIONS[$measure] ?? null;
        $books = array_values(array_unique(array_filter(array_map(static fn (PlanLine $one): ?int => $one->plan->subject->company, $lines))));

        if ($section === null || count($books) !== count($lines)) {
            return self::unknown();
        }

        [$from, $to] = [$lines[0]->from(), $lines[0]->until()];
        $run = ConsolidationRun::query()->withoutGlobalScopes()->where('state', ConsolidationRun::COMPLETED)->whereDate('period_from', $from)->whereDate('period_to', $to)->where('currency_code', $currency)
            ->whereRaw('(select array_agg(company_id order by company_id) from consolidation_run_companies where consolidation_run_id = consolidation_runs.id) = ?::bigint[]', ['{'.implode(',', collect($books)->sort()->all()).'}'])->latest('id')->value('id');
        $out = $run === null ? null : DB::table('consolidation_run_lines')->where('consolidation_run_id', $run)->where('section', $section)->sum('eliminations_amount');

        return $out === null ? self::unknown() : Metric::ok(Money::of((string) BigDecimal::of((string) $out)->abs(), $currency));
    }

    private static function unknown(): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'What these companies have with each other is still in this sum. No report of the group over the same books and days tells it.', 'ما بين هذه الشركات من تعاملات لا يزال داخلاً في هذا المجموع، ولا يوجد تقرير للمجموعة عن الدفاتر والأيام نفسها يذكره.');
    }
}
