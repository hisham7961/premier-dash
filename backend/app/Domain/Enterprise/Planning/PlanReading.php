<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Compared;
use App\Domain\Budgeting\DifferenceParts;
use App\Domain\Budgeting\Versions\HeldPeriod;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Budgeting\Versions\PlanBasis;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The budgets that hold, each beside what happened, what is bound already and what is still free. A plan nobody approved is
 * in none of it. The basis, the tax and the currency are those of the budget, on both sides.
 */
final readonly class PlanReading
{
    /** What is bound already and will be in a figure once it happens. Of what is ordered, an order is in the figure from its day on. */
    private const BOUND = [
        'operating_expenses' => [Commitment::RENT], 'cash_operating_expenses' => [Commitment::RENT], 'service_cost' => [Commitment::SERVICE],
        'paid_from_bank' => [Commitment::ORDER, Commitment::BILL, Commitment::SERVICE, Commitment::RENT, Commitment::TAX, Commitment::LEGAL],
    ];

    /** By what a commitment says where it belongs, for each part of a company a budget can be set on. */
    private const PLACES = [BudgetScope::EXPENSE_CATEGORY => 'expense_category', BudgetScope::PROJECT => 'project', BudgetScope::SUPPLIER => 'supplier'];

    public function __construct(private Actuals $actuals, private Commitments $commitments, private CurrencyConverter $rates, private EntityClock $clock) {}

    /**
     * @param  array<int, LegalEntity>  $companies  by their number
     * @param  callable(string): bool  $holds  whether whoever reads holds a right for all of them
     * @param  ?string  $asOf  as it was known on this day
     * @param  ?callable(HeldPlan): bool  $isWanted
     * @return array{lines: list<PlanLine>, hidden: int}
     */
    public function of(array $companies, string $from, string $to, callable $holds, ?string $asOf = null, ?callable $isWanted = null): array
    {
        $lines = [];
        $hidden = 0;

        foreach ($companies as $id => $company) {
            foreach (PlansInForce::of([$id => EntityBooks::verifiedCompanies($company)], $from, $to, $asOf) as $plan) {
                if ($isWanted !== null && ! $isWanted($plan)) {
                    continue;
                }

                if (! PlansInForce::mayBeRead($plan->subject, $holds)) {
                    $hidden++;

                    continue;
                }

                $line = $this->line($company, $plan, $from, $to, $holds);
                $line === null || $lines[] = $line;
            }
        }

        return ['lines' => $lines, 'hidden' => $hidden];
    }

    /** @param  callable(string): bool  $holds */
    public function line(LegalEntity $company, HeldPlan $plan, string $from, string $to, callable $holds): ?PlanLine
    {
        $periods = $plan->within($from, $to);

        if ($periods === []) {
            return null;
        }

        $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
        [$first, $last] = [$periods[0]->start, end($periods)->end];
        $planned = Metric::ok($plan->total($periods));
        $actuals = $this->actuals->of($plan->subject, array_map(static fn (HeldPeriod $one): array => ['start' => $one->start, 'end' => $one->end], $periods), $plan->currency);
        $begun = array_filter($actuals, static fn (string $start): bool => $start <= $today->toDateString(), ARRAY_FILTER_USE_KEY);
        $actual = $begun === [] ? $actuals[$first] : Pooled::sum(array_values($begun));
        $shape = Compared::shape($plan->periodType, $first, $last, $today);
        [$committed, $bound, $unplaced] = $this->bound($company, $plan, $last, $holds, $today);

        return new PlanLine($plan, (int) $company->id, $periods, $planned, $actual, $actuals, Compared::of($planned, $actual, $plan->direction(), $shape, $plan->alertAt), $shape, $committed, self::free($plan, $planned, $actual, $committed, $begun === []), $bound, $unplaced);
    }

    /**
     * What the difference is made of, as far as it is known.
     *
     * @return list<array{part: string, amount: Metric}>
     */
    public function parts(PlanLine $line): array
    {
        if (! $line->actual->isAvailable()) {
            return [];
        }

        $plan = $line->plan;
        [$first, $last] = [$line->from(), $line->until()];
        $spans = array_map(static fn (HeldPeriod $one): array => ['start' => $one->start, 'end' => $one->end], $line->periods);

        return DifferenceParts::of($line->planned->money(), $line->actual->money(), ['passed' => $line->shape['days_elapsed'], 'all' => $line->shape['days_total']], $this->atPlanRates($line, $first, $last), $this->pieces($plan, $line->periods, $spans), $this->kinds($line, $spans));
    }

    /**
     * @param  callable(string): bool  $holds
     * @return array{Metric, list<Commitment>, int}
     */
    private function bound(LegalEntity $company, HeldPlan $plan, string $until, callable $holds, CarbonImmutable $today): array
    {
        $kinds = self::BOUND[$plan->subject->measure] ?? null;

        if ($plan->direction() !== BudgetMeasure::DIRECTION_SPEND || $until < $today->toDateString()) {
            return [Metric::ok(Money::zero($plan->currency)), [], 0];
        }

        if ($kinds === null) {
            return [$plan->basis() === PlanBasis::ORDERED ? Metric::ok(Money::zero($plan->currency)) : Metric::missing(Unavailable::NO_SOURCE_TELLS_IT, 'Nothing tells what is bound already of this figure.', 'لا مصدر يذكر ما التُزم به سلفاً من هذا الرقم.'), [], 0];
        }

        $sum = Money::zero($plan->currency);
        $bound = $doubts = $hidden = [];
        $unplaced = $noRate = 0;
        $books = EntityBooks::verifiedCompanies($company);
        $hasSeveralBooks = count($books) > 1;
        $book = $plan->subject->company ?? $books[0] ?? null;

        foreach ($this->commitments->of($company, $until) as $one) {
            if (! in_array($one->kind, $kinds, true) || ($plan->subject->company !== null && $one->book !== null && $one->book !== $plan->subject->company)) {
                continue;
            }

            if (! array_all($one->needs(), static fn (string $right): bool => (bool) $holds($right))) {
                $hidden[$one->kind] = true;

                continue;
            }

            // One that says nothing of its books belongs to the company, and to no one of several.
            $belongs = $one->book === null && $hasSeveralBooks && $plan->subject->company !== null ? null : self::belongs($plan, $one);

            if ($belongs !== true) {
                $unplaced += $belongs === null ? 1 : 0;

                continue;
            }

            try {
                $counted = $one->counted($kinds);
                $one->isUnsure && $counted !== $one->amount && $doubts['perhaps_one'] = ['Some of it may be one payment that two places tell of. The larger of the two is counted.', 'قد يكون بعضه دفعة واحدة يذكرها مصدران، ويُحسب الأكبر منهما.'];

                if (! $counted->isPositive()) {
                    continue;
                }

                $amount = $counted === $one->amount && $plan->withTax() === false && $one->withoutTax !== null ? $one->withoutTax : $counted;
                $sum = $sum->plus($this->rates->convert($amount, $plan->currency, $today, $book));
                $bound[] = $counted === $one->amount ? $one : $one->with($counted);
                $one->isAssumed && $doubts['assumed'] = ['Some of it goes on as before, and nobody signed the next one yet.', 'بعضه مستمر على حاله، ولم يوقّع أحد على ما يليه بعد.'];
            } catch (MissingExchangeRateException) {
                $noRate++;
            }
        }

        in_array(Commitment::RENT, $kinds, true) && EntityBooks::whyKeptApart($books) !== null && $doubts['apart'] = ['Costs that come back, taxes and what the law costs are not in it: the books of this company are in several accounts of Odoo.', 'لا يشمل التكاليف المتكررة ولا الضرائب ولا التكاليف القانونية، لأن دفاتر هذه الشركة في أكثر من حساب أودو.'];
        $unplaced === 0 || $doubts['unplaced'] = ["Of {$unplaced} commitments nobody says whether they belong to this budget. They are not in it.", "لا أحد يذكر هل تعود {$unplaced} من الالتزامات إلى هذه الميزانية. وهي غير داخلة فيها."];
        $noRate === 0 || $doubts['no_rate'] = ["{$noRate} commitments are in a currency without a rate and are not in it.", "{$noRate} من الالتزامات بعملة لا سعر صرف لها، وهي غير داخلة فيه."];
        $hidden === [] || $doubts['hidden'] = ['Some kinds of commitments you may not see are not in it.', 'لا يشمل أنواعاً من الالتزامات ليس لك حق الاطلاع عليها.'];
        $told = $doubts === [] ? Metric::ok($sum) : Metric::estimated($sum, implode(' ', array_column($doubts, 0)), [], implode(' ', array_column($doubts, 1)));

        return [$told, $bound, $unplaced];
    }

    /** Whether it belongs to the part of the company the budget is for. Null where it does not say. */
    private static function belongs(HeldPlan $plan, Commitment $one): ?bool
    {
        $subject = $plan->subject;

        if ($subject->scope === BudgetScope::COMPANY) {
            return true;
        }

        $dimension = $subject->covers['dimension'] ?? self::PLACES[$subject->scope] ?? $subject->scope;
        $place = $one->places[$dimension] ?? null;

        return $place === null ? null : in_array($place, $subject->covers === null ? [$subject->member] : array_column($subject->covers['members'], 'key'), true);
    }

    private static function free(HeldPlan $plan, Metric $planned, Metric $actual, Metric $committed, bool $hasNotBegun): Metric
    {
        if ($plan->direction() !== BudgetMeasure::DIRECTION_SPEND) {
            return Metric::missing(Unavailable::NOTHING_TO_COMPARE, 'This is to be earned. Nothing of it is free to spend.', 'هذا مبلغ يُراد كسبه، ولا شيء منه متاح للإنفاق.');
        }

        if (! $actual->isAvailable() && ! $hasNotBegun) {
            return Metric::missingAs($actual);
        }

        $left = $planned->money()->minus($hasNotBegun ? Money::zero($plan->currency) : $actual->money());

        return $committed->isAvailable() ? Metric::ok($left->minus($committed->money()))->asSureAs(...($hasNotBegun ? [$committed] : [$actual, $committed]))
            : Metric::estimated($left, 'What is bound already is not told for this figure, so less may be free.', [], 'ما التُزم به سلفاً غير معروف لهذا الرقم، فقد يكون المتاح أقل.');
    }

    /** What happened, with each currency at the rate the plan was made with. Null where one of them has none. */
    private function atPlanRates(PlanLine $line, string $from, string $to): ?Money
    {
        $plan = $line->plan;
        $by = $this->actuals->inTheirCurrencies($plan->subject, $from, $to, $plan->currency);

        if ($by === null) {
            return null;
        }

        $sum = BigDecimal::zero();

        foreach ($by as $currency => $amount) {
            $rate = $currency === $plan->currency ? '1' : ($plan->rates[$currency] ?? null);

            if ($rate === null || ! $amount->isAvailable()) {
                return null;
            }

            $sum = $sum->plus($amount->money()->amount->multipliedBy($rate));
        }

        return Money::of($sum, $plan->currency);
    }

    /**
     * @param  list<HeldPeriod>  $periods
     * @param  list<array{start: string, end: string}>  $spans
     * @return ?array{planned: string, actual: string}
     */
    private function pieces(HeldPlan $plan, array $periods, array $spans): ?array
    {
        if ($plan->countedBy === null || array_any($periods, static fn (HeldPeriod $one): bool => $one->pieces === null)) {
            return null;
        }

        $counted = array_filter($this->actuals->of($plan->subject, $spans, $plan->currency, $plan->countedBy), static fn (Metric $one): bool => $one->isAvailable());

        return $counted === [] ? null : [
            'planned' => (string) array_reduce($periods, static fn (BigDecimal $sum, HeldPeriod $one): BigDecimal => $sum->plus((string) $one->pieces), BigDecimal::zero()),
            'actual' => (string) array_reduce($counted, static fn (BigDecimal $sum, Metric $one): BigDecimal => $sum->plus((string) $one->decimal()), BigDecimal::zero()),
        ];
    }

    /**
     * The budgets of the same figure by brand, category and the like, where the whole company has one as well.
     *
     * @param  list<array{start: string, end: string}>  $spans
     * @return list<array{planned: string, pieces: string, counted: string}>
     */
    private function kinds(PlanLine $line, array $spans): array
    {
        $whole = $line->plan;

        if ($whole->subject->scope !== BudgetScope::COMPANY || $whole->countedBy === null) {
            return [];
        }

        $beside = PlansInForce::of([$line->company => $whole->subject->company === null ? [] : [$whole->subject->company]], $whole->startsOn, $whole->endsOn);
        $scopes = [];

        foreach ($beside as $one) {
            if ($one->isApproved() && ! $one->isBeside && $one->subject->measure === $whole->subject->measure && $one->subject->scope !== BudgetScope::COMPANY && $one->currency === $whole->currency && $one->countedBy === $whole->countedBy) {
                $periods = $one->within($spans[0]['start'], end($spans)['end']);
                $pieces = count($periods) === count($spans) ? $this->pieces($one, $periods, $spans) : null;
                $scopes[$one->subject->scope][] = $pieces === null ? null : ['planned' => $one->total($periods)->toDecimalString(), 'pieces' => $pieces['planned'], 'counted' => $pieces['actual']];
            }
        }

        return array_find($scopes, static fn (array $its): bool => count($its) > 1 && ! in_array(null, $its, true)) ?? [];
    }
}
