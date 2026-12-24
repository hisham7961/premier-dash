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
        // What it says changes with every day of the books. That it says so is what is new.
        $digest = hash('sha256', json_encode(array_map(static fn (array $one): array => [$one['kind'], $one['item_key']], $found), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($who, $plan, $version, $found, $digest, $measuredNow): ?StrategyPlanReview {
            StrategyPlan::query()->whateverItNeeds()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $before = StrategyPlanReview::query()->whateverItNeeds()->where('strategy_plan_id', $plan->id)->where('strategy_plan_version_id', $version->id)->orderByDesc('id')->first();
            $on = $this->clock->today($who->company)->toDateString();

            if ($before?->digest === $digest) {
                $before->state === StrategyPlanReview::OPEN && $before->update(['found' => $found, 'on_day' => $on]);

                return $before->state === StrategyPlanReview::OPEN ? $before : null;
            }

            $before?->state === StrategyPlanReview::OPEN && $before->update(['state' => $found === [] ? StrategyPlanReview::SETTLED : StrategyPlanReview::REPLACED]);

            return $found === [] ? null : StrategyPlanReview::query()->create([
                'legal_entity_id' => $plan->legal_entity_id, 'strategy_plan_id' => $plan->id, 'strategy_plan_version_id' => $version->id, 'on_day' => $on, 'found' => $found, 'state' => StrategyPlanReview::OPEN, 'digest' => $digest,
                'draft_version_id' => $this->drafted($who, $plan, $version, $found, $measuredNow)?->id,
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

        if ($reasons === []) {
            return null;
        }

        $drafts = $plan->versions()->whateverItNeeds()->where('state', StrategyPlanVersion::DRAFT)->where('written_on_id', $version->id)->orderByDesc('version')->get();
        $theirs = $drafts->first(static fn (StrategyPlanVersion $one): bool => $one->writers !== []);

        if ($theirs !== null) {
            return $theirs;
        }

        $drafts->each(static fn (StrategyPlanVersion $one) => $one->update(['state' => StrategyPlanVersion::LEFT, 'decided_at' => now()]));

        return $this->desk->draft($who, $plan, $version, null, [
            'origin' => StrategyPlanVersion::FROM_A_REVIEW, 'reasons' => $reasons,
            'because' => Said::of('strategy_plans.review.because', ['count' => count($reasons), 'version' => $version->version])->in($version->language),
            'assumptions' => array_map(static fn (array $one): array => isset($measuredNow[$one['key']]) ? [...$one, 'expected' => $measuredNow[$one['key']]] : $one, $version->assumptions),
        ])[0];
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
                        self::told($one['expected'], $figure->metric), self::told($value, $figure->metric), Said::of('strategy_plans.review.effect.assumption_off', ['count' => $this->restingOn($version, $one['metric'])]), $figure->needs);
                }
            }

            $evidence = $one['evidence_ids'] ?? [];

            if ($evidence !== [] && $this->isCorrected($evidence)) {
                $found[] = self::point('evidence_changed', $one['key'], true, Said::of('strategy_plans.review.evidence_changed', ['text' => $one['text']]), null, null, Said::of('strategy_plans.review.effect.evidence_changed'), $one['needs'] ?? []);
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
            if ($written === null || Knowledge::digestOf([$section => $written->section($section)]) !== Knowledge::digestOf([$section => $who->section($section)])) {
                $found[] = self::point('profile_changed', $section, in_array($section, [Section::MARKETS, Section::GOALS, Section::LIMITS, Section::OFFERS], true),
                    Said::of('strategy_plans.review.profile_changed', ['section' => Said::of('strategy_core.sections.'.$section)]), null, null, Said::of('strategy_plans.review.effect.profile_changed'));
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
                $found[] = self::point($kind, $country, true, Said::of('strategy_plans.review.'.$kind, ['country' => PlaceName::of($country)]), null, null, Said::of('strategy_plans.review.effect.'.$kind), [Permissions::LEGAL_VIEW]);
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

            if (! in_array($progress->state, [GoalProgress::BEHIND, GoalProgress::MISSED], true)) {
                continue;
            }

            $left = $progress->left->decimal();
            $pace = $left === null ? null : GoalProgress::perMonth($left, $today, CarbonImmutable::parse($result->target_on));
            $ahead = $line['forecast']->isAvailable() ? $line['forecast'] : null;
            $kind = $progress->state === GoalProgress::MISSED ? 'result_missed' : 'result_behind';
            $found[] = self::point($kind, $result->key, true, Said::of('strategy_plans.review.'.$kind, ['name' => $result->name]), self::said($progress->target), self::said($line['actual']), match (true) {
                $ahead !== null => Said::of('strategy_plans.review.effect.forecast', ['ahead' => InSentence::amount(self::said($ahead)), 'on' => InSentence::day($result->target_on->toDateString())]),
                default => Said::of('strategy_plans.review.effect.no_forecast'),
            }, $result->needs, $kind === 'result_missed' || $pace === null ? [Said::of('strategy_plans.review.ways.move_the_day'), Said::of('strategy_plans.review.ways.lower_the_target')] : [
                Said::of('strategy_plans.review.ways.keep_the_target', ['pace' => InSentence::amount(self::told($pace, $line['actual']))]), Said::of('strategy_plans.review.ways.move_the_day'), Said::of('strategy_plans.review.ways.lower_the_target'),
            ]);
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
                    Said::of('strategy_plans.review.effect.work', ['count' => $waiting]), $its->needs);
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private function analyses(StrategyPlanVersion $version): array
    {
        $pinned = array_merge([], ...array_column($version->analyses, 'items'));
        $gone = $pinned === [] ? 0 : StrategyAnalysisItem::query()->whateverItNeeds()->whereKey($pinned)->where('state', '<>', StrategyAnalysisItem::KEPT)->count();

        return $gone === 0 ? [] : [self::point('analyses_changed', null, false, Said::of('strategy_plans.review.analyses_changed', ['count' => $gone]), null, null, Said::of('strategy_plans.review.effect.analyses_changed'))];
    }

    /** @return list<array<string, mixed>> */
    private function days(Knowledge $who, StrategyPlanVersion $version): array
    {
        return $version->ends_on->toDateString() >= $this->clock->today($who->company)->toDateString() ? []
            : [self::point('days_are_over', null, true, Said::of('strategy_plans.review.days_are_over', ['day' => InSentence::day($version->ends_on->toDateString())]), null, null, Said::of('strategy_plans.review.effect.days_are_over'))];
    }

    /** @param  list<int>  $ids */
    private function isCorrected(array $ids): bool
    {
        return StrategyEvidence::query()->whateverItNeeds()->whereIn('supersedes_id', $ids)->exists();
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
     * @param  list<string>  $needs
     * @param  list<Said>  $ways
     * @return array<string, mixed>
     */
    private static function point(string $kind, ?string $item, bool $isMaterial, Said $said, ?string $was, ?string $now, Said $effect, array $needs = [], array $ways = []): array
    {
        return ['kind' => $kind, 'item_key' => $item, 'is_material' => $isMaterial, 'said' => $said->toKept(), 'was' => $was, 'now' => $now, 'effect' => $effect->toKept(), 'ways' => Said::allToKept($ways), 'needs' => $needs];
    }
}
