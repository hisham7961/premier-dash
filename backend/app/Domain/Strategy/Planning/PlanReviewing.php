<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyEvidence;
use App\Models\StrategyKeyResult;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Looks again at a plan in force: what it took for granted, what it was read out of, the law it was written against,
 * how far it has come. What changed is told with the old and the new, and where strategy rests on it a draft is
 * written on the plan. The plan itself stays, and no target is touched: that is for whoever decides.
 */
final readonly class PlanReviewing
{
    /** Sections of the profile a strategy is written from. */
    private const WRITTEN_FROM = [Section::ACTIVITIES, Section::OFFERS, Section::MARKETS, Section::SEGMENTS, Section::POSITIONING, Section::GOALS, Section::LIMITS];

    /** By how many hundredths of its whole way a goal may fall further behind before a point that was set aside is told again. */
    private const FURTHER_BEHIND = 10;

    public function __construct(
        private CompanyFigures $figures, private GoalsMeasured $scorecard, private EvidenceDesk $evidence, private CompanyKnowledge $knowledge, private LawUnderAPlan $law,
        private PlanDesk $desk, private EntityClock $clock, private InsideOneCompany $inside, private AuditLogger $audit,
    ) {}

    /** The open review of a plan after another look, or null where nothing has changed. It reads as nobody, and each point says what it takes to be read. */
    public function look(Knowledge $who, StrategyPlan $plan): ?StrategyPlanReview
    {
        return $this->inside->run($who->company, fn (): ?StrategyPlanReview => $this->looked($who, $plan));
    }

    /** @return list<string> */
    public function setAside(StrategyPlanReview $review, string $because, User $by): array
    {
        if ($review->state !== StrategyPlanReview::OPEN) {
            return ['not_open'];
        }

        DB::transaction(function () use ($review, $because, $by): void {
            $review->update(['state' => StrategyPlanReview::SET_ASIDE, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because]);
            // A draft nobody wrote on goes with it. One a person took up is theirs.
            $review->draft?->writers === [] && $review->draft->state === StrategyPlanVersion::DRAFT && $review->draft->update(['state' => StrategyPlanVersion::LEFT, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->audit->log('strategy.plan.review_set_aside', $review->plan, ['review' => (int) $review->id], actor: $by);
        });

        return [];
    }

    private function looked(Knowledge $who, StrategyPlan $plan): ?StrategyPlanReview
    {
        $version = $plan->state === StrategyPlan::IN_FORCE ? $plan->inForce()->whateverItNeeds()->first() : null;

        if ($version === null) {
            return null;
        }

        [$assumed, $measuredNow] = $this->assumptions($who, $version);
        $found = [...$assumed, ...$this->profile($who, $version), ...$this->law($who, $version), ...$this->results($who, $version), ...$this->work($who, $plan, $version), ...$this->analyses($version), ...$this->days($who, $version)];
        // What somebody set aside stays aside for as long as it is what it was then.
        $aside = $this->setAsideSoFar($version);
        $found = array_values(array_filter($found, static fn (array $one): bool => ! self::isAsItWas($one['mark'], $aside[$one['kind'].'|'.$one['item_key']] ?? null)));
        $measuredNow = array_intersect_key($measuredNow, array_flip(array_column(array_filter($found, static fn (array $one): bool => $one['kind'] === 'assumption_off'), 'item_key')));
        // What it says changes with every day of the books. That it says so is what is new.
        $digest = hash('sha256', json_encode(array_map(static fn (array $one): array => [$one['kind'], $one['item_key']], $found), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($who, $plan, $version, $found, $digest, $measuredNow): ?StrategyPlanReview {
            StrategyPlan::query()->whateverItNeeds()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $before = StrategyPlanReview::query()->whateverItNeeds()->where('strategy_plan_id', $plan->id)->where('strategy_plan_version_id', $version->id)->orderByDesc('id')->first();
            $on = $this->clock->today($who->company)->toDateString();

            if ($before?->state === StrategyPlanReview::OPEN && $before->digest === $digest) {
                $before->update(['found' => $found, 'on_day' => $on]);
                $this->broughtUpToDate($version, $before, $found, $measuredNow);

                return $before;
            }

            $before?->state === StrategyPlanReview::OPEN && $before->update(['state' => $found === [] ? StrategyPlanReview::SETTLED : StrategyPlanReview::REPLACED]);

            $draft = $this->drafted($who, $plan, $version, $found, $measuredNow);

            return $found === [] ? null : StrategyPlanReview::query()->create([
                'legal_entity_id' => $plan->legal_entity_id, 'strategy_plan_id' => $plan->id, 'strategy_plan_version_id' => $version->id, 'on_day' => $on, 'found' => $found, 'state' => StrategyPlanReview::OPEN, 'digest' => $digest,
                'draft_version_id' => $draft?->id,
            ]);
        });
    }

    /**
     * A draft on the plan with what was found and what was measured in place of what was supposed. One that a person
     * writes on already is left to them.
     *
     * @param  list<array<string, mixed>>  $found
     * @param  array<string, string>  $measuredNow
     */
    private function drafted(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $version, array $found, array $measuredNow): ?StrategyPlanVersion
    {
        $reasons = array_values(array_filter($found, static fn (array $one): bool => $one['is_material']));

        $drafts = $plan->versions()->whateverItNeeds()->where('state', StrategyPlanVersion::DRAFT)->where('written_on_id', $version->id)->orderByDesc('version')->get();
        $theirs = $drafts->first(static fn (StrategyPlanVersion $one): bool => $one->writers !== []);

        if ($theirs !== null) {
            return $reasons === [] ? null : $theirs;
        }

        // What was suggested for reasons that are gone is no suggestion any more.
        $drafts->each(static fn (StrategyPlanVersion $one) => $one->update(['state' => StrategyPlanVersion::LEFT, 'decided_at' => now()]));

        if ($reasons === []) {
            return null;
        }

        return $this->desk->draft($who, $plan, $version, null, [
            'origin' => StrategyPlanVersion::FROM_A_REVIEW, ...self::saysOf($version, $reasons, $measuredNow),
        ])[0];
    }

    /**
     * A draft nobody took up says what its review says today, and not what it said when it was written.
     *
     * @param  list<array<string, mixed>>  $found
     * @param  array<string, string>  $measuredNow
     */
    private function broughtUpToDate(StrategyPlanVersion $version, StrategyPlanReview $review, array $found, array $measuredNow): void
    {
        $draft = $review->draft_version_id === null ? null : StrategyPlanVersion::query()->whateverItNeeds()->lockForUpdate()->find($review->draft_version_id);
        $reasons = array_values(array_filter($found, static fn (array $one): bool => $one['is_material']));

        if ($draft?->state !== StrategyPlanVersion::DRAFT || $draft->writers !== [] || $reasons === []) {
            return;
        }

        $says = self::saysOf($version, $reasons, $measuredNow);

        // What comes back from the database has its keys in another order, which is no change.
        if ($draft->reasons != $says['reasons'] || $draft->assumptions != $says['assumptions']) {
            $draft->update([...$says, 'revision' => $draft->revision + 1]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $reasons
     * @param  array<string, string>  $measuredNow
     * @return array{reasons: list<array<string, mixed>>, because: string, assumptions: list<array<string, mixed>>}
     */
    private static function saysOf(StrategyPlanVersion $version, array $reasons, array $measuredNow): array
    {
        return [
            'reasons' => $reasons, 'because' => Said::of('strategy_plans.review.because', ['count' => count($reasons), 'version' => $version->version])->in($version->language),
            'assumptions' => array_map(static fn (array $one): array => isset($measuredNow[$one['key']]) ? [...$one, 'expected' => $measuredNow[$one['key']]] : $one, $version->assumptions),
        ];
    }

    /** @return array<string, array<string, string|null>> how each point stood when somebody last set it aside, by its kind and what it is about */
    private function setAsideSoFar(StrategyPlanVersion $version): array
    {
        $marks = [];

        foreach (StrategyPlanReview::query()->whateverItNeeds()->where('strategy_plan_version_id', $version->id)->where('state', StrategyPlanReview::SET_ASIDE)->orderBy('decided_at')->orderBy('id')->get() as $review) {
            foreach ($review->found as $one) {
                $marks[$one['kind'].'|'.$one['item_key']] = $one['mark'] ?? [];
            }
        }

        return $marks;
    }

    /**
     * Whether a point is no news to whoever set it aside: the same law, the same paper, a figure that is no further
     * off than it was, a goal that has not fallen much further behind.
     *
     * @param  array<string, string|null>  $now
     * @param  array<string, string|null>|null  $then
     */
    private static function isAsItWas(array $now, ?array $then): bool
    {
        if ($then === null || $then === []) {
            return false;
        }

        if (isset($now['value'], $then['value'], $now['expected'])) {
            [$is, $was] = [BigDecimal::of($now['value'])->minus($now['expected']), BigDecimal::of($then['value'])->minus($now['expected'])];
            $isNearer = $is->getSign() === $was->getSign() && $is->abs()->isLessThanOrEqualTo($was->abs());

            return $isNearer || ! GoalProgress::isFarFrom($then['value'], $now['value'], (string) $now['tolerance']);
        }

        if (isset($now['behind'], $then['behind'])) {
            return BigDecimal::of($now['behind'])->minus($then['behind'])->isLessThan(self::FURTHER_BEHIND);
        }

        return ($now['same'] ?? null) === ($then['same'] ?? null) && array_keys($now) === array_keys($then);
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, string>} what was found, and what is measured now by the key of the assumption */
    private function assumptions(Knowledge $who, StrategyPlanVersion $version): array
    {
        $found = $now = [];
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());

        foreach ($version->assumptions as $one) {
            if (isset($one['metric'])) {
                $figure = $this->figures->metric($who->company, $one['metric'], GoalSpan::endingBy($one['over'], $one['over'] === GoalSpan::DAY ? $today : $today->subDay()));
                $value = $figure->metric->isAvailable() ? $figure->metric->decimal() : null;

                if ($value !== null && GoalProgress::isFarFrom($one['expected'], $value, $one['tolerance'])) {
                    $now[$one['key']] = $value;
                    $found[] = self::point('assumption_off', $one['key'], true, Said::of('strategy_plans.review.assumption_off', ['figure' => MeasuredBy::said($one['metric'])]),
                        self::told($one['expected'], $figure->metric), self::told($value, $figure->metric), Said::of('strategy_plans.review.effect.assumption_off', ['count' => $this->restingOn($version, $one['metric'])]),
                        ['value' => $value, 'expected' => $one['expected'], 'tolerance' => $one['tolerance']], $figure->needs);
                }
            }

            $evidence = $one['evidence_ids'] ?? [];

            $by = $this->correctedBy($evidence);

            if ($by !== []) {
                $found[] = self::point('evidence_changed', $one['key'], true, Said::of('strategy_plans.review.evidence_changed', ['text' => $one['text']]), null, null, Said::of('strategy_plans.review.effect.evidence_changed'), ['same' => implode(',', $by)], $one['needs'] ?? []);
            }
        }

        return [$found, $now];
    }

    /** @return list<array<string, mixed>> */
    private function profile(Knowledge $who, StrategyPlanVersion $version): array
    {
        $then = $version->profile_version_id === null ? null : StrategyProfileVersion::query()->find($version->profile_version_id);

        if ($version->profile_version_id === $who->versionId || ! $who->isWritten()) {
            return [];
        }

        $written = $then === null ? null : $this->knowledge->at($then);
        $found = [];

        foreach (self::WRITTEN_FROM as $section) {
            $isNow = Knowledge::digestOf([$section => $who->section($section)]);

            if ($written === null || Knowledge::digestOf([$section => $written->section($section)]) !== $isNow) {
                $found[] = self::point('profile_changed', $section, in_array($section, [Section::MARKETS, Section::GOALS, Section::LIMITS, Section::OFFERS], true),
                    Said::of('strategy_plans.review.profile_changed', ['section' => Said::of('strategy_core.sections.'.$section)]), null, null, Said::of('strategy_plans.review.effect.profile_changed'), ['same' => $isNow]);
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private function law(Knowledge $who, StrategyPlanVersion $version): array
    {
        $found = [];

        foreach ($this->law->under($who, $version) as $country => $standing) {
            $mark = LawUnderAPlan::mark($standing);

            if ($standing->state === LegalStanding::BLOCKED || ($mark !== null && isset($version->law_marks[$country]) && $version->law_marks[$country] !== $mark)) {
                $kind = $standing->state === LegalStanding::BLOCKED ? 'law_blocks_it' : 'law_changed';
                $found[] = self::point($kind, $country, true, Said::of('strategy_plans.review.'.$kind, ['country' => PlaceName::of($country)]), null, null, Said::of('strategy_plans.review.effect.'.$kind), ['same' => $mark], [Permissions::LEGAL_VIEW]);
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private function results(Knowledge $who, StrategyPlanVersion $version): array
    {
        $found = [];
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());

        foreach ($this->scorecard->of($who, $version, $version->keyResults()->whateverItNeeds()->orderBy('position')->get()) as $line) {
            /** @var StrategyKeyResult $result */
            $result = $line['result'];
            $progress = $line['progress'];

            $since = CarbonImmutable::parse($line['days']?->startDate() ?? $result->baseline_on);

            // A count nobody took again is no news of the goal, and that is news.
            if ($progress->state === GoalProgress::NOT_KNOWN && $result->measure === StrategyKeyResult::COUNTED && GoalProgress::isOld($since, $today, CarbonImmutable::parse($result->target_on))) {
                $found[] = self::point('result_not_counted', $result->key, false, Said::of('strategy_plans.review.result_not_counted', ['name' => $result->name, 'day' => InSentence::day($since->toDateString())]),
                    null, null, Said::of('strategy_plans.review.effect.result_not_counted'), ['same' => $since->toDateString()], $result->needs);
            }

            if (! in_array($progress->state, [GoalProgress::BEHIND, GoalProgress::MISSED], true)) {
                continue;
            }

            $left = $progress->left->decimal();
            $pace = $left === null ? null : GoalProgress::perMonth($left, $today, CarbonImmutable::parse($result->target_on));
            $ahead = $line['forecast']->isAvailable() ? $line['forecast'] : null;
            $kind = $progress->state === GoalProgress::MISSED ? 'result_missed' : 'result_behind';
            $keep = $left !== null && BigDecimal::of($left)->isNegative() ? 'keep_the_target_less' : 'keep_the_target';
            $found[] = self::point($kind, $result->key, true, Said::of('strategy_plans.review.'.$kind, ['name' => $result->name]), self::said($progress->target), self::said($line['actual']), match (true) {
                $ahead !== null => Said::of('strategy_plans.review.effect.forecast', ['ahead' => InSentence::amount(self::said($ahead)), 'on' => InSentence::day($result->target_on->toDateString())]),
                default => Said::of('strategy_plans.review.effect.no_forecast'),
            }, ['behind' => self::behind($result, $progress)], $result->needs, $kind === 'result_missed' || $pace === null ? [Said::of('strategy_plans.review.ways.move_the_day'), Said::of('strategy_plans.review.ways.lower_the_target')] : [
                Said::of('strategy_plans.review.ways.'.$keep, ['pace' => InSentence::amount(self::told($pace, $line['actual']))]), Said::of('strategy_plans.review.ways.move_the_day'), Said::of('strategy_plans.review.ways.lower_the_target'),
            ], $ahead === null ? [] : [Permissions::DASHBOARD_VIEW_FORECASTS]);
        }

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private function work(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $version): array
    {
        $steps = PlanProgress::newest($plan);
        $initiatives = $version->initiatives()->whateverItNeeds()->get()->keyBy('key');
        $found = [];

        foreach (Roadmap::of($initiatives, $steps, $this->clock->today($who->company)->toDateString()) as $one) {
            $its = $initiatives[$one['key']];
            $state = $steps[$one['key']]['state'] ?? null;
            $kind = match (true) {
                $state === StrategyPlanStep::DROPPED => 'work_dropped',
                $state === StrategyPlanStep::HELD_UP => 'work_held_up',
                $one['is_late'] => 'work_late',
                default => null,
            };

            if ($kind !== null) {
                $waiting = $initiatives->filter(static fn ($other): bool => in_array($its->key, $other->waits_for, true))->count();
                $found[] = self::point($kind, $its->key, $kind === 'work_dropped', Said::of('strategy_plans.review.'.$kind, ['name' => $its->name]), $its->due_on?->toDateString(), $steps[$one['key']]['on'] ?? null,
                    Said::of('strategy_plans.review.effect.work', ['count' => $waiting]), ['same' => $kind === 'work_late' ? $its->due_on?->toDateString() : ($steps[$one['key']]['on'] ?? null)], $its->needs);
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private function analyses(StrategyPlanVersion $version): array
    {
        $pinned = array_merge([], ...array_column($version->analyses, 'items'));
        $gone = $pinned === [] ? [] : StrategyAnalysisItem::query()->whateverItNeeds()->whereKey($pinned)->where('state', '<>', StrategyAnalysisItem::KEPT)->orderBy('id')->pluck('id')->all();

        return $gone === [] ? [] : [self::point('analyses_changed', null, false, Said::of('strategy_plans.review.analyses_changed', ['count' => count($gone)]), null, null, Said::of('strategy_plans.review.effect.analyses_changed'), ['same' => implode(',', $gone)])];
    }

    /** @return list<array<string, mixed>> */
    private function days(Knowledge $who, StrategyPlanVersion $version): array
    {
        return $version->ends_on->toDateString() >= $this->clock->today($who->company)->toDateString() ? []
            : [self::point('days_are_over', null, true, Said::of('strategy_plans.review.days_are_over', ['day' => InSentence::day($version->ends_on->toDateString())]), null, null, Said::of('strategy_plans.review.effect.days_are_over'), ['same' => $version->ends_on->toDateString()])];
    }

    /**
     * What stands in the place of evidence by now, over every correction of a correction.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function correctedBy(array $ids): array
    {
        $by = [];

        while ($ids !== []) {
            $ids = array_values(array_diff(StrategyEvidence::query()->whateverItNeeds()->whereIn('supersedes_id', $ids)->orderBy('id')->pluck('id')->all(), $by));
            $by = [...$by, ...$ids];
        }

        return $by;
    }

    /** How far a goal is behind an even way, in hundredths of its whole way. */
    private static function behind(StrategyKeyResult $result, GoalProgress $progress): ?string
    {
        $from = $result->baseline === null ? null : Metric::fromKept($result->baseline)->decimal();
        $whole = $from === null ? null : BigDecimal::of($result->target)->minus($from)->abs();

        return $whole === null || $whole->isZero() || $progress->variance->decimal() === null ? null
            : (string) BigDecimal::of($progress->variance->decimal())->abs()->multipliedBy(100)->dividedBy($whole, 1, RoundingMode::HalfUp);
    }

    private function restingOn(StrategyPlanVersion $version, string $metric): int
    {
        return $version->keyResults()->whateverItNeeds()->where('metric', $metric)->count();
    }

    /** A number as whoever reads it would write it, in the unit of a figure it belongs to. */
    private static function told(string $value, Metric $like): string
    {
        $money = $like->money();

        return $money === null ? $value : Money::of($value, $money->currency)->toResponseString().' '.$money->currency;
    }

    private static function said(Metric $metric): string
    {
        return $metric->isAvailable() && $metric->decimal() !== null ? self::told($metric->decimal(), $metric) : '?';
    }

    /**
     * @param  array<string, string|null>  $mark  how it stands, for whether it is news to whoever set it aside
     * @param  list<string>  $needs
     * @param  list<Said>  $ways
     * @param  list<string>  $effectNeeds  what it takes to read the effect, beyond what the point takes
     * @return array<string, mixed>
     */
    private static function point(string $kind, ?string $item, bool $isMaterial, Said $said, ?string $was, ?string $now, Said $effect, array $mark, array $needs = [], array $ways = [], array $effectNeeds = []): array
    {
        return ['kind' => $kind, 'item_key' => $item, 'is_material' => $isMaterial, 'said' => $said->toKept(), 'was' => $was, 'now' => $now, 'effect' => $effect->toKept(), 'effect_needs' => $effectNeeds, 'ways' => Said::allToKept($ways), 'mark' => $mark, 'needs' => $needs];
    }
}
