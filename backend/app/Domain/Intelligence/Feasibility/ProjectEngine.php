<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Whether a planned project pays: its cash by month, what it earns, when the money is back, and what of
 * all that is not known.
 *
 * Profit and cash are two lines and never one. An outlay leaves the cash on the day it is paid and the
 * profit only as it wears out; money tied up in stock is cash and no cost; a sale paid later is profit
 * first. What is sold leaves the books with the sale: it wears out no further, and what it had not worn out
 * by then is a cost of that month. {@see ProjectCase} says between the two what makes the difference.
 *
 * Nothing is filled in. A month without an amount is unknown and takes every sum it stands in with it, a
 * rate to discount with that nobody gave leaves no present value, and a case nobody described is not there.
 */
final class ProjectEngine
{
    /** Changes whenever the same plan would come to other figures. */
    public const VERSION = '2';

    /**
     * How far a single line is moved to see what the plan depends on. No forecast: the same four steps for
     * every plan, so that two can be laid beside each other.
     *
     * @var list<string>
     */
    public const STEPS = ['-20', '-10', '10', '20'];

    /**
     * What is moved, and which lines move with it. A price moves the sales alone; a volume moves what each
     * sale costs as well.
     *
     * @var array<string, list<string>>
     */
    public const LEVERS = [
        'price' => [LineKind::REVENUE],
        'volume' => [LineKind::REVENUE, LineKind::VARIABLE_COST],
        'variable_cost' => [LineKind::VARIABLE_COST],
        'fixed_cost' => [LineKind::FIXED_COST],
        'outlay' => [LineKind::OUTLAY],
    ];

    /** The rates that turn the currencies are those of the company named, or of the only account there is. */
    public function __construct(private readonly CurrencyConverter $converter) {}

    public function work(ProjectPlan $plan, ?int $companyId = null): ProjectFigures
    {
        [$ledger, $rates] = $this->ledger($plan, $companyId);
        $cases = [PlanCase::BASE => ProjectCase::of($plan, PlanCase::asPlanned(), $ledger)];

        foreach ($plan->cases as $name => $case) {
            $cases[$name] = ProjectCase::of($plan, $case, $ledger);
        }

        return new ProjectFigures(
            $plan, $cases, $this->sensitivity($plan, $ledger, $cases[PlanCase::BASE]), $rates, self::VERSION,
        );
    }

    /**
     * The lines of the plan by kind, once as they are earned or owed and once as the money moves.
     *
     * @return array{0: array<string, array<string, MonthlyAmounts>>, 1: list<array<string, mixed>>}
     */
    private function ledger(ProjectPlan $plan, ?int $companyId): array
    {
        $ledger = ['owed' => [], 'cash' => [], 'worn' => [LineKind::OUTLAY => new MonthlyAmounts], 'left' => [LineKind::OUTLAY => new MonthlyAmounts]];
        [$soldIn, $notSaid] = self::sales($plan);

        foreach (LineKind::ALL as $kind) {
            $ledger['owed'][$kind] = new MonthlyAmounts;
            $ledger['cash'][$kind] = new MonthlyAmounts;
        }

        $rates = [];

        foreach ($plan->lines as $line) {
            foreach ($line->amounts as $month => $given) {
                [$amount, $why] = $given === null
                    ? [null, MonthlyAmounts::NO_AMOUNT]
                    : $this->inPlanCurrency($plan, $line->currency, $given, $companyId, $rates);

                foreach (['owed' => $month, 'cash' => $month + $line->cashAfterMonths] as $side => $on) {
                    $amount === null
                        ? $ledger[$side][$line->kind]->miss($on, $line->key, $why)
                        : $ledger[$side][$line->kind]->add($on, $amount);
                }

                if ($line->kind === LineKind::OUTLAY) {
                    self::wear($ledger['worn'][LineKind::OUTLAY], $ledger['left'][LineKind::OUTLAY], $line, $month, $amount, $why, $plan->months, $soldIn[$line->key] ?? null);
                    self::sellsUnnamed($ledger['left'][LineKind::OUTLAY], $line, $month, $amount, $notSaid, $soldIn[$line->key] ?? null);
                }
            }
        }

        return [$ledger, array_values($rates)];
    }

    /**
     * In which month each outlay is sold, by its key, and the sales of which nobody said what is sold. A plan
     * with one outlay sells that one.
     *
     * @return array{0: array<string, int>, 1: array<string, int>}
     */
    private static function sales(ProjectPlan $plan): array
    {
        $outlays = array_values(array_filter($plan->lines, static fn (PlanLine $line): bool => $line->kind === LineKind::OUTLAY));
        $soldIn = $notSaid = [];

        foreach ($plan->lines as $line) {
            if ($line->kind !== LineKind::RESIDUAL) {
                continue;
            }

            $which = $line->sells ?? (count($outlays) === 1 ? $outlays[0]->key : null);

            if ($which === null) {
                $notSaid[$line->key] = $line->soldIn();
            } else {
                $soldIn[$which] = min($soldIn[$which] ?? $line->soldIn(), $line->soldIn());
            }
        }

        return [$soldIn, array_filter($notSaid, static fn (int $in): bool => $outlays !== [])];
    }

    /**
     * What a sale takes out of the books is not known where nobody said which outlay is sold and this one, for
     * all anybody knows, had not worn out by then.
     *
     * @param  array<string, int>  $notSaid
     */
    private static function sellsUnnamed(MonthlyAmounts $left, PlanLine $line, int $paid, ?BigDecimal $amount, array $notSaid, ?int $soldIn): void
    {
        foreach ($notSaid as $sale => $in) {
            $isGone = ($amount !== null && $amount->isZero()) || $paid > $in
                || ($soldIn !== null && $soldIn >= $paid && $soldIn <= $in)
                || ($line->usefulLifeMonths !== null && $in - $paid >= $line->usefulLifeMonths);

            if (! $isGone) {
                $left->miss($in, $sale, MonthlyAmounts::NOT_SAID_WHICH);
            }
        }
    }

    /**
     * An outlay as a cost: the same share in each month after it is paid, to nothing at the end of its life.
     * One that is sold before wears out up to the month of the sale, and the rest leaves the books in it.
     */
    private static function wear(
        MonthlyAmounts $worn, MonthlyAmounts $left, PlanLine $line, int $paid, ?BigDecimal $amount, ?string $why, int $last, ?int $soldIn,
    ): void {
        if ($amount !== null && $amount->isZero()) {
            return;
        }

        $isSold = $soldIn !== null && $soldIn >= $paid;
        $life = $line->usefulLifeMonths;

        if ($isSold && $soldIn === $paid) {
            // Bought and sold in one month: nothing of it wore out.
            $amount === null ? $left->miss($soldIn, $line->key, (string) $why) : $left->add($soldIn, $amount);

            return;
        }

        $last = $isSold ? $soldIn : $last;
        $before = BigDecimal::zero();

        for ($nth = 1; $paid + $nth <= max($last, $paid + 1) && $nth <= ($life ?? 1); $nth++) {
            if ($amount === null || $life === null) {
                $worn->miss(min($paid + $nth, $last), $line->key, $amount === null ? (string) $why : MonthlyAmounts::NO_LIFE);

                continue;
            }

            // What has worn by now less what had worn before, so that the months add up to the whole.
            $sofar = $amount->multipliedBy($nth)->dividedBy($life, Money::SCALE + 6, RoundingMode::HalfUp);
            $worn->add($paid + $nth, $sofar->minus($before));
            $before = $sofar;
        }

        if ($isSold && $amount !== null && $life !== null) {
            $left->add($soldIn, $amount->minus($before));
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $rates
     * @return array{0: ?BigDecimal, 1: ?string}
     */
    private function inPlanCurrency(ProjectPlan $plan, string $currency, string $amount, ?int $companyId, array &$rates): array
    {
        if ($currency === $plan->currency || BigDecimal::of($amount)->isZero()) {
            return [BigDecimal::of($amount), null];
        }

        if ($plan->ratesOn === null) {
            return [null, MonthlyAmounts::NO_RATE_DAY];
        }

        if (! $this->converter->hasOneTableFor($companyId)) {
            return [null, MonthlyAmounts::NOBODYS_RATES];
        }

        $on = CarbonImmutable::parse($plan->ratesOn);

        try {
            $rates[$currency] ??= [
                'from' => $currency, 'to' => $plan->currency, 'on' => $plan->ratesOn,
                'one_unit' => $this->converter->convert(Money::of('1', $currency), $plan->currency, $on, $companyId)->toDecimalString(),
                'age_days' => $this->converter->conversionAgeDays($currency, $plan->currency, $on, $companyId),
            ];

            return [$this->converter->convertRaw($amount, $currency, $plan->currency, $on, $companyId)->amount, null];
        } catch (MissingExchangeRateException) {
            return [null, MonthlyAmounts::NO_RATE];
        }
    }

    /**
     * What becomes of the plan when one thing in it moves and the rest stays, and how far it may move
     * before the plan brings nothing.
     *
     * @param  array<string, array<string, MonthlyAmounts>>  $ledger
     * @return list<array<string, mixed>>
     */
    private function sensitivity(ProjectPlan $plan, array $ledger, ProjectCase $base): array
    {
        $rows = [];

        foreach (self::LEVERS as $lever => $kinds) {
            if (! array_intersect($kinds, array_map(static fn (PlanLine $line) => $line->kind, $plan->lines))) {
                continue;
            }

            $steps = [];

            foreach (self::STEPS as $step) {
                $moved = ProjectCase::of(
                    $plan, PlanCase::of(['changes' => array_fill_keys($kinds, $step)]), $ledger, whole: false,
                );
                $steps[] = [
                    'change_percent' => $step, 'net_cash' => $moved->netCash,
                    'npv' => $moved->npv, 'payback_months' => $moved->payback,
                ];
            }

            $rows[] = [
                'lever' => $lever, 'moves' => $kinds, 'steps' => $steps,
                'net_cash_is_nought_at' => self::turningPoint($base->netCash, $steps[2]['net_cash']),
                'npv_is_nought_at' => self::turningPoint($base->npv, $steps[2]['npv']),
            ];
        }

        return $rows;
    }

    /**
     * The change in per cent at which a figure comes to nothing.
     *
     * Every one of these figures is a straight line in every lever, so two points of it are enough: the
     * plan as it is, and the plan ten per cent on.
     */
    private static function turningPoint(Metric $asPlanned, Metric $tenMore): Metric
    {
        if (! $asPlanned->isAvailable()) {
            return Metric::missingAs($asPlanned);
        }

        $here = BigDecimal::of((string) $asPlanned->money()?->amount);
        $perTen = BigDecimal::of((string) $tenMore->money()?->amount)->minus($here);
        $change = $perTen->isZero()
            ? null
            : $here->negated()->multipliedBy(10)->dividedBy($perTen, 1, RoundingMode::HalfUp);

        // Nothing falls by more than the whole of itself, and beyond tenfold it is another plan.
        if ($change === null || $change->isLessThan(-100) || $change->isGreaterThan(1000)) {
            return PlanWords::missing('no_turning_point');
        }

        return PlanWords::restingOn($asPlanned, $change);
    }
}
