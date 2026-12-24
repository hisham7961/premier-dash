<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyEvidence;
use App\Models\StrategyInitiative;
use App\Models\StrategyParty;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The analyses a strategy stands on. Every point has a source, a day and a standing; an empty place stays empty
 * and says what it lacks. A point is replaced and never changed, so that a plan can say which ones it was read with.
 */
final readonly class AnalysisDesk
{
    /** Where a point can stand, by the kind of analysis. */
    public const PLACES = [
        StrategyAnalysis::SWOT => ['strength', 'weakness', 'opportunity', 'threat'],
        StrategyAnalysis::PESTLE => ['political', 'economic', 'social', 'technological', 'legal', 'environmental'],
        StrategyAnalysis::FORCES => ['rivalry', 'entrants', 'substitutes', 'buyers', 'suppliers'],
        StrategyAnalysis::BCG => ['offer'],
        StrategyAnalysis::POSITIONING => ['us', 'party'],
        StrategyAnalysis::SCENARIOS => ['case'],
        StrategyAnalysis::CAPITAL => ['option'],
    ];

    /** A share or a growth somebody published, with what it counts, or something that stands in for it and says so. */
    public const PUBLISHED = 'published';

    public const PROXY = 'proxy';

    /** From the weakest to the strongest, for a point that rests on several. */
    private const BY_STRENGTH = [Standing::CONFLICTING, Standing::UNKNOWN, Standing::ESTIMATED, Standing::INFERRED, Standing::OWNER_STATED, Standing::OBSERVED_PUBLIC, Standing::VERIFIED_INTERNAL];

    public function __construct(private EvidenceDesk $evidence, private ProjectEngine $engine, private EntityClock $clock, private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $frame */
    public function open(Knowledge $who, string $kind, string $name, array $frame, ?StrategyPlan $plan, User $by): StrategyAnalysis
    {
        $analysis = StrategyAnalysis::query()->create([
            'legal_entity_id' => $who->company->id, 'strategy_plan_id' => $plan?->id, 'kind' => $kind, 'name' => $name, 'state' => StrategyAnalysis::LIVE, 'frame' => $frame, 'made_by' => $by->id, 'profile_version_id' => $who->versionId,
        ]);
        $this->audit->log('strategy.analysis.opened', $analysis, ['kind' => $kind], actor: $by);

        return $analysis;
    }

    /** @param  array<string, mixed>  $with  name, frame, state */
    public function change(StrategyAnalysis $analysis, array $with, User $by): void
    {
        $analysis->update($with);
        $this->audit->log('strategy.analysis.changed', $analysis, ['fields' => array_keys($with)], actor: $by);
    }

    /**
     * @param  array<string, mixed>  $says  place, text, language, weight, on, says, evidence_ids, source_name, address
     * @return array{0: StrategyAnalysisItem|null, 1: list<string>}
     */
    public function add(Knowledge $who, StrategyAnalysis $analysis, array $says, User $by, ?StrategyAnalysisItem $insteadOf = null): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $says['evidence_ids'] ?? [])));
        $evidence = StrategyEvidence::query()->whereKey($ids)->get();
        $numbers = $says['says'] ?? [];
        isset($numbers['party_id']) && $numbers['party_id'] = StrategyParty::whichCountsFor((int) $numbers['party_id']);
        $problems = array_values(array_filter([
            $analysis->state !== StrategyAnalysis::LIVE ? 'analysis_is_over' : null,
            in_array($says['place'], self::PLACES[$analysis->kind], true) ? null : 'no_such_place',
            // Law and tax stand in the compliance center and are read from there.
            $analysis->kind === StrategyAnalysis::PESTLE && $says['place'] === 'legal' ? 'law_is_not_written_here' : null,
            $evidence->count() !== count($ids) ? 'evidence_not_found' : null,
            $insteadOf !== null && ! in_array($insteadOf->state, [StrategyAnalysisItem::KEPT, StrategyAnalysisItem::SUGGESTED], true) ? 'replaced_already' : null,
            isset($says['on']) && $this->clock->isYetToCome($who->company, $says['on']) ? 'day_to_come' : null,
            ...$this->whatItsKindAsks($who, $analysis, $numbers, $evidence),
        ]));

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        if ($analysis->kind === StrategyAnalysis::CAPITAL && isset($numbers['project'])) {
            $figures = $this->engine->work(ProjectPlan::of($numbers['project']), WhoseRates::of((int) $who->company->id));
            $numbers = [...$numbers, 'project' => $figures->plan, 'figures' => $figures, 'engine_version' => $figures->engineVersion];
        }

        return DB::transaction(function () use ($who, $analysis, $says, $numbers, $evidence, $insteadOf, $by): array {
            // Where nothing else stands behind it, it is the word of whoever wrote it, and says so.
            if ($evidence->isEmpty()) {
                $evidence = collect([$this->evidence->keep($who->company, new EvidenceDraft(
                    EvidenceKind::STATEMENT, array_filter(['text' => $says['text'], 'by' => $says['source_name'] ?? (int) $by->id, 'address' => $says['address'] ?? null]), Standing::OWNER_STATED,
                    Said::of('strategy_plans.in_words', ['words' => $says['text']]), happenedFrom: $says['on'] ?? null,
                ))]);
            }

            $item = $this->keep($analysis, [
                'place' => $says['place'], 'text' => $says['text'], 'language' => $says['language'], 'says' => $numbers, 'weight' => $says['weight'] ?? null,
                'on_day' => $says['on'] ?? $this->clock->today($who->company)->toDateString(), 'found_by' => StrategyAnalysisItem::BY_PERSON, 'state' => StrategyAnalysisItem::KEPT, 'decided_by' => $by->id, 'decided_at' => now(),
            ], $evidence, bin2hex(random_bytes(16)));
            $insteadOf?->update(['state' => StrategyAnalysisItem::REPLACED, 'replaced_by_id' => $item->id]);
            $this->audit->log('strategy.analysis.point', $analysis, ['place' => $says['place'], 'instead_of' => $insteadOf?->id], actor: $by);

            return [$item, []];
        });
    }

    /**
     * A point the engines came upon. It is suggested, and becomes part of the analysis when a person keeps it.
     *
     * @param  non-empty-list<StrategyEvidence>  $evidence
     * @return bool whether it is new
     */
    public function suggest(StrategyAnalysis $analysis, string $place, string $what, Said $said, string $on, array $evidence): bool
    {
        $identity = hash('sha256', $place.':'.$what);
        $stood = StrategyAnalysisItem::query()->whateverItNeeds()->where('strategy_analysis_id', $analysis->id)->where('identity', $identity)->orderByDesc('id')->first();

        // The same as it was, or left out by somebody in this shape: nobody is asked again.
        if ($stood !== null && Said::fromKept($stood->said)->toKept() == $said->toKept()) {
            return false;
        }

        $item = $this->keep($analysis, ['place' => $place, 'said' => $said->toKept(), 'on_day' => $on, 'found_by' => StrategyAnalysisItem::BY_ENGINE, 'state' => StrategyAnalysisItem::SUGGESTED], collect($evidence), $identity, hashed: true);
        $stood?->state === StrategyAnalysisItem::SUGGESTED && $stood->update(['state' => StrategyAnalysisItem::REPLACED, 'replaced_by_id' => $item->id]);

        return true;
    }

    /** @return list<string> */
    public function decide(StrategyAnalysisItem $item, bool $keep, ?string $because, User $by): array
    {
        if (in_array($item->state, [StrategyAnalysisItem::REPLACED, $keep ? StrategyAnalysisItem::KEPT : StrategyAnalysisItem::LEFT_OUT], true)) {
            return ['nothing_changes'];
        }

        $item->update(['state' => $keep ? StrategyAnalysisItem::KEPT : StrategyAnalysisItem::LEFT_OUT, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because]);

        // What was found before of the same thing gives way to the word somebody kept now.
        if ($keep) {
            StrategyAnalysisItem::query()->whateverItNeeds()->where('strategy_analysis_id', $item->strategy_analysis_id)->where('identity', $item->identity)->where('id', '<', $item->id)->where('state', StrategyAnalysisItem::KEPT)
                ->update(['state' => StrategyAnalysisItem::REPLACED, 'replaced_by_id' => $item->id]);
        }

        $this->audit->log('strategy.analysis.decided', $item->analysis, ['item' => (int) $item->id, 'kept' => $keep], actor: $by);

        return [];
    }

    /**
     * @param  array<string, mixed>  $numbers
     * @param  Collection<int, StrategyEvidence>  $evidence
     * @return list<string|null>
     */
    private function whatItsKindAsks(Knowledge $who, StrategyAnalysis $analysis, array $numbers, Collection $evidence): array
    {
        $isShown = $evidence->contains(PlanWriting::isShown(...));

        return match ($analysis->kind) {
            StrategyAnalysis::BCG => [
                isset($numbers['basis'], $numbers['growth'], $numbers['our_share'], $numbers['largest_rival_share'], $numbers['year']) ? null : 'numbers_are_missing',
                isset($numbers['our_share'], $numbers['largest_rival_share']) && BigDecimal::of($numbers['our_share'])->plus($numbers['largest_rival_share'])->isGreaterThan(100) ? 'more_than_the_whole' : null,
                blank($numbers['definition'] ?? null) ? 'say_what_is_counted' : null,
                // A share nobody can look up is an invented one.
                ($numbers['basis'] ?? null) === self::PUBLISHED && ! $isShown ? 'needs_a_published_source' : null,
                // And one that is contradicted, corrected since or of unknown worth carries no share either.
                ($numbers['basis'] ?? null) === self::PUBLISHED && $isShown && ! $evidence->contains(self::holds(...)) ? 'source_does_not_hold' : null,
                ($numbers['basis'] ?? null) === self::PROXY && blank($numbers['stands_for'] ?? null) ? 'say_what_it_stands_for' : null,
                isset($numbers['offer_key']) && ! in_array($numbers['offer_key'], array_map(static fn (Statement $one): string => $one->key, $who->offers()), true) ? 'not_in_the_profile' : null,
            ],
            StrategyAnalysis::POSITIONING => [
                isset($numbers['x']) || isset($numbers['y']) ? null : 'numbers_are_missing',
                isset($numbers['party_id']) && ! StrategyParty::query()->whereKey($numbers['party_id'])->where('state', StrategyParty::CONFIRMED)->exists() ? 'party_not_found' : null,
            ],
            StrategyAnalysis::SCENARIOS => [
                ($numbers['levers'] ?? []) === [] ? 'numbers_are_missing' : null,
                array_intersect(array_column($numbers['levers'] ?? [], 'lever'), SimulationEngine::REQUIRES_VOLUME) !== [] && ! in_array(Lever::SALES_VOLUME, array_column($numbers['levers'] ?? [], 'lever'), true) ? 'price_needs_a_volume' : null,
            ],
            StrategyAnalysis::CAPITAL => [
                isset($numbers['amount'], $numbers['currency'], $numbers['basis'], $numbers['use']) ? null : 'numbers_are_missing',
                in_array($numbers['basis'] ?? null, PlanWriting::NAMES_ITS_SOURCE, true) && blank($numbers['source'] ?? null) && $evidence->isEmpty() ? 'needs_a_source' : null,
                isset($numbers['plan_id']) && ! StrategyPlan::query()->whereKey($numbers['plan_id'])->exists() ? 'plan_not_found' : null,
                isset($numbers['initiative_key']) && ! self::isWorkOf($numbers['plan_id'] ?? $analysis->strategy_plan_id, $numbers['initiative_key']) ? 'initiative_not_there' : null,
            ],
            default => [],
        };
    }

    private static function holds(StrategyEvidence $one): bool
    {
        return PlanWriting::isShown($one) && ! in_array($one->standing, [Standing::CONFLICTING, Standing::UNKNOWN], true) && ! StrategyEvidence::query()->whateverItNeeds()->where('supersedes_id', $one->id)->exists();
    }

    /** Work is named within a plan. A key that looks alike in another plan is other work. */
    private static function isWorkOf(int|string|null $plan, string $key): bool
    {
        return $plan !== null && StrategyInitiative::query()->where('key', $key)->whereHas('version', static fn (Builder $its): Builder => $its->where('strategy_plan_id', (int) $plan)
            ->whereNotIn('state', [StrategyPlanVersion::LEFT, StrategyPlanVersion::REFUSED]))->exists();
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  Collection<int, StrategyEvidence>  $evidence
     */
    private function keep(StrategyAnalysis $analysis, array $says, Collection $evidence, string $identity, bool $hashed = false): StrategyAnalysisItem
    {
        $item = StrategyAnalysisItem::query()->create([
            'legal_entity_id' => $analysis->legal_entity_id, 'strategy_analysis_id' => $analysis->id, 'created_at' => now(), 'identity' => $hashed ? $identity : hash('sha256', $identity), ...$says,
            'standing' => $evidence->map(static fn (StrategyEvidence $one): string => $one->standing)->sortBy(static fn (string $one): int => (int) array_search($one, self::BY_STRENGTH, true))->first(),
            'needs' => $evidence->flatMap(static fn (StrategyEvidence $one): array => $one->needs)->when($analysis->kind === StrategyAnalysis::CAPITAL, static fn (Collection $needs): Collection => $needs->push(Permissions::STRATEGY_VIEW_FINANCE))->unique()->values()->all(),
        ]);
        $evidence->each(fn (StrategyEvidence $one) => $this->evidence->attach($item, $one, EvidenceKind::SUPPORTS));

        return $item;
    }
}
