<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanStep;
use App\Models\StrategyScore;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * How well a company is set up for its strategy, out of parts that are each worked out in one stated way. A part
 * nobody can work out is missing and not nought, and what stands in the way is told beside any value. It says how
 * one company does over time; two companies of different kinds are not ranked by it.
 */
final readonly class StrategicHealth
{
    public const MODEL = 'plans.health';

    /** What each part weighs until somebody changes it. */
    public const WEIGHTS = ['financial' => '25', 'growth' => '15', 'competitive' => '15', 'operations' => '15', 'retention' => '10', 'legal' => '10', 'goals' => '10'];

    public const LEAST_COVERAGE = '50';

    /** The score of the brand, which another piece keeps among the scores of the company. */
    private const BRAND = 'presence.brand';

    /** Months of results that are looked at. */
    private const MONTHS = 12;

    public function __construct(private CompanyFigures $figures, private ScoreDesk $desk, private ReadsTheLaw $law, private GoalsMeasured $scorecard, private EntityClock $clock) {}

    /** @return array{score: Score, how: array<string, Said>, needs: list<string>, confidence: Confidence, comparable: Said, business_model: string|null} */
    public function of(Knowledge $who): array
    {
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
        $year = GoalSpan::endingBy(GoalSpan::TWELVE_MONTHS, $today->subDay());
        [$law, $blockers] = $this->lawOf($who);
        [$financial, $howFinancial] = $this->monthsInProfit($who, $year);
        [$growth, $howGrowth] = $this->growth($who, 'net_invoiced_sales', $year);
        [$retention, $howRetention] = $this->growth($who, 'recurring_revenue', $year);
        $cash = $this->figures->metric($who->company, 'cash', DateRange::of($today->toDateString(), $today->toDateString()))->metric;

        if ($cash->decimal() !== null && BigDecimal::of($cash->decimal())->isNegative()) {
            $blockers[] = Said::of('strategy_plans.health.blockers.no_cash');
        }

        if ($financial === '0') {
            $blockers[] = Said::of('strategy_plans.health.blockers.no_month_in_profit');
        }

        [$goals, $howGoals] = $this->goals($who);
        [$competitive, $howCompetitive] = $this->brand($who);
        [$operations, $howOperations] = $this->operations($who, $year);
        $score = $this->desk->work(self::MODEL, ['financial' => $financial, 'growth' => $growth, 'competitive' => $competitive, 'operations' => $operations, 'retention' => $retention, 'legal' => $law, 'goals' => $goals], $who->company, $blockers);

        return [
            'score' => $score,
            'how' => ['financial' => $howFinancial, 'growth' => $howGrowth, 'competitive' => $howCompetitive, 'operations' => $howOperations, 'retention' => $howRetention, 'legal' => Said::of('strategy_plans.health.how.legal'), 'goals' => $howGoals],
            'needs' => array_values(array_unique([...$this->figures->needs($who->company, ['net_profit', 'net_invoiced_sales', 'recurring_revenue', 'delivery_on_time_rate', 'cash']), Permissions::LEGAL_VIEW])),
            'confidence' => self::confidence($score), 'comparable' => Said::of('strategy_plans.health.only_with_itself'), 'business_model' => self::businessModel($who),
        ];
    }

    /** Kept as it stands today, for its trend. Worked out as nobody, so that it is the same whoever reads it. */
    public function keep(Knowledge $who): StrategyScore
    {
        $told = $this->of($who);

        return $this->desk->keep($told['score'], $who, null, $told['needs']);
    }

    /** What kind of business it is, by its profile. A score stands beside another only within one kind. */
    public static function businessModel(Knowledge $who): ?string
    {
        foreach ($who->identity() as $one) {
            if ($one->key === 'identity:model' || $one->key === 'model') {
                $codes = is_array($one->value) ? ($one->value['codes'] ?? []) : [];
                sort($codes);

                return $codes === [] ? null : implode('+', $codes);
            }
        }

        return null;
    }

    /** @return Said|array{en: string, ar: string} what the company lives of, for whoever reads the name of the line */
    public static function kindInWords(?string $model): Said|array
    {
        if ($model === null) {
            return Said::of('strategy_plans.portfolio.unknown_kind');
        }

        $in = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => Said::of('strategy_know.models.'.$one)->in($locale), explode('+', $model)));

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /** @return array{0: string|Said, 1: Said} the share of the months known that ended with a profit */
    private function monthsInProfit(Knowledge $who, DateRange $year): array
    {
        $months = array_map(static fn (Figure $one): Metric => $one->metric, $this->figures->series($who->company, 'net_profit', 'month', $year));
        $known = array_values(array_filter($months, static fn (Metric $one): bool => $one->isAvailable() && $one->decimal() !== null));
        $how = Said::of('strategy_plans.health.how.financial', ['known' => count($known), 'of' => self::MONTHS]);

        if (count($known) < 6) {
            $first = array_find($months, static fn (Metric $one): bool => ! $one->isAvailable()) ?? $this->figures->metric($who->company, 'net_profit', $year)->metric;

            return [$first->isAvailable() ? Said::of('strategy_plans.health.missing.too_few_months') : Said::of('strategy_plans.health.missing.not_known', ['why' => $first->explained()]), $how];
        }

        $good = count(array_filter($known, static fn (Metric $one): bool => BigDecimal::of($one->decimal())->isPositive()));

        return [(string) BigDecimal::of($good * 100)->dividedBy(count($known), 0, RoundingMode::HalfUp), $how];
    }

    /**
     * Twelve months against the twelve before: the same is 50, half as much again or more is 100, half or less is 0.
     *
     * @return array{0: string|Said, 1: Said}
     */
    private function growth(Knowledge $who, string $metric, DateRange $year): array
    {
        $how = Said::of('strategy_plans.health.how.change', ['figure' => MeasuredBy::said($metric)]);

        if (CompanyFigures::standsOnOneDay($metric)) {
            return [Said::of('strategy_plans.health.missing.no_earlier_day'), $how];
        }

        [$now, $was] = [$this->figures->metric($who->company, $metric, $year)->metric, $this->figures->metric($who->company, $metric, GoalSpan::before(GoalSpan::TWELVE_MONTHS, $year))->metric];

        if (! $now->isAvailable() || ! $was->isAvailable()) {
            return [Said::of('strategy_plans.health.missing.not_known', ['why' => ($now->isAvailable() ? $was : $now)->explained()]), $how];
        }

        $change = GoalProgress::changePercent($was->decimal(), $now->decimal());

        return $change === null ? [Said::of('strategy_plans.health.missing.nothing_before'), $how]
            : [(string) self::within(BigDecimal::of(50)->plus($change)), Said::of('strategy_plans.health.how.changed_by', ['figure' => MeasuredBy::said($metric), 'change' => $change])];
    }

    /** @return array{0: string|Said, 1: Said} */
    private function brand(Knowledge $who): array
    {
        $newest = StrategyScore::query()->where('model', self::BRAND)->whereNotNull('value')->orderByDesc('id')->first();
        $how = Said::of('strategy_plans.health.how.competitive');

        return $newest === null || $newest->worked_on->toDateString() < $this->clock->today($who->company)->subDays(120)->toDateString()
            ? [Said::of('strategy_plans.health.missing.no_brand_score'), $how] : [(string) $newest->value, $how];
    }

    /** @return array{0: string|Said, 1: Said} */
    private function operations(Knowledge $who, DateRange $year): array
    {
        $rate = $this->figures->metric($who->company, 'delivery_on_time_rate', $year)->metric;

        return [$rate->isAvailable() && $rate->decimal() !== null ? (string) self::within(BigDecimal::of($rate->decimal())) : Said::of('strategy_plans.health.missing.not_known', ['why' => $rate->explained()]), Said::of('strategy_plans.health.how.operations')];
    }

    /** @return array{0: string|Said, 1: list<Said>} */
    private function lawOf(Knowledge $who): array
    {
        $places = $who->countries('present');
        $points = $blockers = [];

        foreach ($places as $country) {
            $standing = $this->law->standing($who->company, $country);

            if ($standing->state === LegalStanding::BLOCKED) {
                $blockers = [...$blockers, Said::of('strategy_plans.health.blockers.law', ['country' => PlaceName::of($country)])];
            }

            $points[] = match ($standing->state) {
                LegalStanding::CLEAR => 100,
                LegalStanding::PARTLY_KNOWN => 50,
                LegalStanding::BLOCKED => 0,
                default => $standing->said(),
            };
        }

        $unknown = array_find($points, static fn (int|Said $one): bool => $one instanceof Said);

        return [match (true) {
            $points === [] => Said::of('strategy_plans.health.missing.no_place'),
            $unknown instanceof Said => $unknown,
            default => (string) intdiv(array_sum($points), count($points)),
        }, $blockers];
    }

    /** @return array{0: string|Said, 1: Said} */
    private function goals(Knowledge $who): array
    {
        $good = $known = 0;

        foreach (StrategyPlan::query()->where('state', StrategyPlan::IN_FORCE)->with('inForce')->get() as $plan) {
            $counts = $plan->inForce === null ? [] : $this->scorecard->standing($who, $plan->inForce, $plan->inForce->keyResults()->get())['counts'];
            $good += ($counts[GoalProgress::REACHED] ?? 0) + ($counts[GoalProgress::ON_TRACK] ?? 0);
            $known += array_sum($counts) - ($counts[GoalProgress::NOT_KNOWN] ?? 0);
            $steps = PlanProgress::newest($plan);
            $today = $this->clock->today($who->company)->toDateString();

            foreach ($plan->inForce?->initiatives()->whereNotNull('due_on')->where('due_on', '<', $today)->pluck('key') ?? [] as $key) {
                $known++;
                $good += ($steps[$key]['state'] ?? null) === StrategyPlanStep::DONE ? 1 : 0;
            }
        }

        return [$known === 0 ? Said::of('strategy_plans.health.missing.no_goals') : (string) intdiv($good * 100, $known), Said::of('strategy_plans.health.how.goals', ['good' => $good, 'known' => $known])];
    }

    private static function confidence(Score $score): Confidence
    {
        $why = Said::of('strategy_plans.health.coverage', ['coverage' => (string) BigDecimal::of($score->coverage)->toScale(0, RoundingMode::HalfUp)]);

        return Confidence::of(match (true) {
            $score->value === null => Confidence::UNKNOWN,
            bccomp($score->coverage, '85', 2) >= 0 => Confidence::HIGH,
            bccomp($score->coverage, '65', 2) >= 0 => Confidence::MEDIUM,
            default => Confidence::LOW,
        }, $why);
    }

    private static function within(BigDecimal $value): BigDecimal
    {
        return $value->isNegative() ? BigDecimal::zero() : ($value->isGreaterThan(100) ? BigDecimal::of(100) : $value);
    }
}
