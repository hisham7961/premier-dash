<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAnalysis;
use App\Models\StrategyInitiative;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyScore;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/** What the plans say on the surfaces every piece shares. */
final readonly class PlansTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    private const MOST_FACTS = 8;

    private const MOST_WAITING = 20;

    public function __construct(private GoalsMeasured $scorecard, private EntityClock $clock, private CompanyKnowledge $knowledge) {}

    public function cards(TowerAsk $ask): array
    {
        $cards = [];
        $plan = StrategyPlan::query()->with('inForce')->where('state', StrategyPlan::IN_FORCE)->orderBy('id')->get();
        $health = $this->health();
        $isWithheld = $health === null && StrategyScore::query()->whateverItNeeds()->where('model', StrategicHealth::MODEL)->exists();

        // What is there and not for this reader is left out, and not told as if nobody had worked it out.
        if (! $isWithheld) {
            $cards[] = $health === null
                ? new TowerCard('plans.health', Said::of('strategy_plans.health.name'), TowerCard::UNKNOWN, Said::of('strategy_plans.tower.no_health'), link: PlanPages::HEALTH)
                : new TowerCard('plans.health', Said::of('strategy_plans.health.name'), $health->value === null ? TowerCard::UNKNOWN : ($health->blockers === [] ? TowerCard::PLAIN : TowerCard::WATCH), $health->value === null
                    ? Said::of('strategy_plans.tower.too_little') : Said::of('strategy_plans.tower.health', ['value' => self::asOnItsPage((string) $health->value)]), asOf: $health->worked_on->toDateString(), coverage: $health->coverage, link: PlanPages::HEALTH);
        }

        if ($plan->isEmpty()) {
            return [...$cards, new TowerCard('plans.goals', Said::of('strategy_plans.tower.goals'), TowerCard::UNKNOWN, Said::of('strategy_plans.tower.no_plan'), link: PlanPages::ALL)];
        }

        [$good, $bad, $unknown, $asOf] = $this->results($ask, $plan->all());
        $late = $this->late($plan->all(), $ask->who->company);
        $cards[] = new TowerCard('plans.goals', Said::of('strategy_plans.tower.goals'), match (true) {
            $bad > 0 => TowerCard::WATCH,
            $good > 0 => $unknown === 0 ? TowerCard::GOOD : TowerCard::PLAIN,
            default => TowerCard::UNKNOWN,
        }, Said::of('strategy_plans.tower.results', ['good' => $good, 'bad' => $bad, 'unknown' => $unknown]), count: $good + $bad + $unknown, asOf: $asOf ?? $ask->days->endDate(), link: PlanPages::OBJECTIVES);
        $late === 0 || $cards[] = new TowerCard('plans.late', Said::of('strategy_plans.tower.late'), TowerCard::ACT, Said::of('strategy_plans.tower.late_ones', ['count' => $late]), count: $late, link: PlanPages::INITIATIVES);

        return $cards;
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $holds = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        $versions = StrategyPlanVersion::query()->with('plan')->where('state', StrategyPlanVersion::WAITING)->orderBy('submitted_at')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyPlanVersion $one): Waiting => new Waiting('plans.version', (int) $one->id, Said::of('strategy_plans.waiting.version', ['plan' => $one->name, 'version' => $one->version]), Severity::HIGH, $one->submitted_at->toDateString(), PlanPages::version((int) $one->strategy_plan_id, $one->version), isTheirs: $holds(Permissions::STRATEGY_APPROVE) && ! in_array((int) $reader->id, $one->writers, true)));
        $reviews = StrategyPlanReview::query()->with('plan')->where('state', StrategyPlanReview::OPEN)->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyPlanReview $one): Waiting => new Waiting('plans.review', (int) $one->id, Said::of('strategy_plans.waiting.review', ['plan' => $one->plan->name, 'count' => count($one->found)]),
                array_any($one->found, static fn (array $point): bool => $point['is_material']) ? Severity::MEDIUM : Severity::LOW, $one->on_day->toDateString(), PlanPages::plan((int) $one->strategy_plan_id), isTheirs: $holds(Permissions::STRATEGY_PREPARE)));

        return [...Waiting::atMost(self::MOST_WAITING, $versions, $putOff), ...Waiting::atMost(self::MOST_WAITING, $reviews, $putOff)];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';
        $found = [];

        foreach (StrategyPlan::query()->where(static fn (Builder $any): Builder => $any->where('name', 'ilike', $like)->orWhereHas('versions.objectives', static fn (Builder $its): Builder => $its->where('name', 'ilike', $like)))->orderByDesc('id')->limit($limit)->get() as $one) {
            $found[] = new Found('plan', (int) $one->id, $one->name, PlanPages::plan((int) $one->id), Said::of('strategy_plans.states.'.$one->state));
        }

        foreach (StrategyInitiative::query()->with('version.plan')->whereHas('version', static fn (Builder $its): Builder => $its->where('state', StrategyPlanVersion::IN_FORCE))->where('name', 'ilike', $like)->orderBy('id')->limit($limit)->get() as $one) {
            $found[] = new Found('initiative', (int) $one->id, $one->name, PlanPages::plan((int) $one->version->strategy_plan_id), Said::of('strategy_plans.found.of_a_plan', ['plan' => $one->version->plan->name]));
        }

        foreach (StrategyAnalysis::query()->where('state', StrategyAnalysis::LIVE)->where('name', 'ilike', $like)->orderByDesc('id')->limit($limit)->get() as $one) {
            $found[] = new Found('analysis', (int) $one->id, $one->name, PlanPages::analysis((int) $one->id), Said::of('strategy_plans.analyses.'.$one->kind));
        }

        return array_slice($found, 0, $limit);
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        [$from, $to] = [$ask->days->startDate(), $ask->days->endDate()];
        $all = static fn (Builder $query): Builder => $ask->reader === null ? $query->whateverItNeeds() : $query;
        $facts = [];

        foreach ($all(StrategyPlanVersion::query())->whereIn('state', [StrategyPlanVersion::IN_FORCE, StrategyPlanVersion::REPLACED])->whereBetween('decided_at', [$ask->days->start->startOfDay()->utc(), $ask->days->end->endOfDay()->utc()])->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get() as $one) {
            $facts[] = new BriefFact(Said::of('strategy_plans.brief.approved', ['plan' => $one->name, 'version' => $one->version]), Severity::MEDIUM, $one->decided_at->toDateString(), link: PlanPages::plan((int) $one->strategy_plan_id));
        }

        foreach ($all(StrategyPlanReview::query())->with(['plan' => static fn ($its) => $its->whateverItNeeds()])->where('state', StrategyPlanReview::OPEN)->whereBetween('on_day', [$from, $to])->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get() as $review) {
            foreach (array_filter($review->found, static fn (array $point): bool => $point['is_material']) as $point) {
                if ($ask->reader === null || Needed::holds($ask->reader, $point['needs'], (int) $ask->who->company->id)) {
                    $facts[] = new BriefFact(Said::fromKept($point['said']), Severity::HIGH, $review->on_day->toDateString(), needs: $point['needs'], link: PlanPages::plan((int) $review->strategy_plan_id));
                }
            }
        }

        foreach ($all(StrategyPlanStep::query())->whereBetween('on_day', [$from, $to])->whereIn('state', [StrategyPlanStep::DONE, StrategyPlanStep::HELD_UP])->whereNull('milestone_key')->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get() as $step) {
            // A key says which work it is within its own plan, and a draft has no work that was done.
            $name = $all(StrategyInitiative::query())->where('key', $step->initiative_key)->whereHas('version', static fn (Builder $its): Builder => $its->whateverItNeeds()->where('strategy_plan_id', $step->strategy_plan_id)
                ->whereIn('state', [StrategyPlanVersion::IN_FORCE, StrategyPlanVersion::REPLACED]))->orderByDesc('strategy_plan_version_id')->value('name');
            $name === null || $facts[] = new BriefFact(Said::of('strategy_plans.brief.'.$step->state, ['work' => $name]), $step->state === StrategyPlanStep::HELD_UP ? Severity::MEDIUM : Severity::LOW, $step->on_day->toDateString(), needs: $step->needs, link: PlanPages::plan((int) $step->strategy_plan_id));
        }

        // A day without a word about the work does not mean that nothing was done.
        return $facts === [] ? null : BriefPart::of('plans', Said::of('strategy_plans.title'), array_slice($facts, 0, $ask->most(self::MOST_FACTS * 2)));
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $health = $this->health();
        $model = StrategicHealth::businessModel($this->knowledge->of($company)->without($reader));
        $why = static fn (string $what): Said => Said::of('strategy_plans.portfolio.'.$what);
        $isLess = StrategyScore::query()->whateverItNeeds()->where('model', StrategicHealth::MODEL)->count() !== StrategyScore::query()->where('model', StrategicHealth::MODEL)->count();
        $plans = StrategyPlan::query()->with('inForce')->where('state', StrategyPlan::IN_FORCE)->get()->all();

        return new PortfolioRow($company, [
            // Companies of different kinds do not stand in one line, so the kind is part of the name of the line.
            new PortfolioFact(StrategicHealth::MODEL.'.'.($model ?? 'unknown_kind'), Said::of('strategy_plans.portfolio.health', ['kind' => StrategicHealth::kindInWords($model)]),
                value: $health?->value === null ? null : self::asOnItsPage((string) $health->value), whyNone: $health?->value === null ? $why($isLess ? 'not_shown' : ($health === null ? 'not_yet' : 'too_little')) : null,
                asOf: $health?->worked_on->toDateString(), coverage: $health?->coverage, link: PlanPages::HEALTH),
            new PortfolioFact('plans.in_force', Said::of('strategy_plans.portfolio.in_force'), value: (string) count($plans), link: PlanPages::ALL),
            new PortfolioFact('plans.late', Said::of('strategy_plans.portfolio.late'), value: $plans === [] ? null : (string) $this->late($plans, $company), whyNone: $plans === [] ? Said::of('strategy_plans.tower.no_plan') : null, link: PlanPages::INITIATIVES),
        ], $isLess);
    }

    /** One decimal, and what follows it is cut, as the page of the health shows it. */
    private static function asOnItsPage(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(1, RoundingMode::Down)->strippedOfTrailingZeros();
    }

    private function health(): ?StrategyScore
    {
        return StrategyScore::query()->where('model', StrategicHealth::MODEL)->orderByDesc('worked_on')->orderByDesc('id')->first();
    }

    /**
     * @param  array<int, StrategyPlan>  $plans
     * @return array{0: int, 1: int, 2: int, 3: string|null} going as they should, not, and not known, and the day of the oldest reading they rest on
     */
    private function results(TowerAsk $ask, array $plans): array
    {
        $all = $days = [];

        foreach ($plans as $plan) {
            $stands = $plan->inForce === null ? ['counts' => [], 'as_of' => null] : $this->scorecard->standing($ask->who, $plan->inForce, $plan->inForce->keyResults()->get());
            $days[] = $stands['as_of'];

            foreach ($stands['counts'] as $state => $count) {
                $all[$state] = ($all[$state] ?? 0) + $count;
            }
        }

        return [($all[GoalProgress::REACHED] ?? 0) + ($all[GoalProgress::ON_TRACK] ?? 0), ($all[GoalProgress::BEHIND] ?? 0) + ($all[GoalProgress::MISSED] ?? 0), $all[GoalProgress::NOT_KNOWN] ?? 0, array_filter($days) === [] ? null : min(array_filter($days))];
    }

    /** @param  array<int, StrategyPlan>  $plans */
    private function late(array $plans, LegalEntity $company): int
    {
        $today = $this->clock->today($company)->toDateString();

        return array_sum(array_map(static fn (StrategyPlan $plan): int => $plan->inForce === null ? 0
            : count(array_filter(Roadmap::of($plan->inForce->initiatives()->get()->keyBy('key'), PlanProgress::newest($plan), $today), static fn (array $one): bool => $one['is_late'])), $plans));
    }
}
