<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyOpportunity as One;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyOpportunityReview;
use App\Models\StrategyPaperVersion;
use App\Models\User;

/**
 * The stages of an opportunity, where each may go, and what has to stand first.
 *
 * Nothing skips a stage forward. Each may be turned down or put off with a reason, and anything prepared may go back.
 */
final readonly class StagesOfAnOpportunity
{
    /** The one stage a stage goes on to. */
    private const ON = [
        One::DISCOVER => One::QUALIFY, One::QUALIFY => One::RESEARCH, One::RESEARCH => One::EVALUATE, One::EVALUATE => One::SIMULATE, One::SIMULATE => One::PLAN, One::PLAN => One::AWAITING,
        One::APPROVED => One::IN_PROGRESS, One::IN_PROGRESS => One::COMPLETED, One::COMPLETED => One::OUTCOME_REVIEW, One::OUTCOME_REVIEW => One::LEARNED,
    ];

    /** Conditions that rest on the paper, which only those who may see money read. */
    private const OF_THE_PAPER = ['paper', 'no_gaps', 'paper_budget', 'paper_in_time', 'yes_stands', 'evidence_still_holds', 'written_of_today'];

    public function __construct(private LawOfThePlace $law, private EvidenceDesk $evidence, private EntityClock $clock, private ChanceScore $score) {}

    /** @return list<string> every stage it could be taken to from here by a person */
    public static function from(string $stage): array
    {
        $at = array_search($stage, One::IN_PREPARATION, true);

        return array_values(array_filter([
            self::ON[$stage] ?? null,
            ...($at === false ? [] : [...array_slice(One::IN_PREPARATION, 0, $at), One::REJECTED, One::DEFERRED]),
            ...match ($stage) {
                One::APPROVED => [One::PLAN, One::DEFERRED, One::ABANDONED],
                One::IN_PROGRESS => [One::ABANDONED],
                One::ABANDONED => [One::OUTCOME_REVIEW, One::QUALIFY],
                One::REJECTED, One::DEFERRED, One::LEARNED => [One::QUALIFY],
                default => [],
            },
        ]));
    }

    /** Going there is not going on, so it takes a reason. */
    public static function takesAReason(string $from, string $to): bool
    {
        return (self::ON[$from] ?? null) !== $to;
    }

    /** A settled one that is taken up again begins another round. */
    public static function isTakenUpAgain(string $from, string $to): bool
    {
        return in_array($from, [One::REJECTED, One::DEFERRED, One::ABANDONED, One::LEARNED], true) && $to === One::QUALIFY;
    }

    /**
     * What has to stand before it goes on, and whether it does. Whoever may not see what a condition rests on is
     * told that there is one and not how it stands.
     *
     * @return list<array{key: string, said: Said, is_met: bool|null, withheld: bool}>
     */
    public function conditions(One $one, string $to, Knowledge $who, ?User $reader = null): array
    {
        if ((self::ON[$one->stage] ?? null) !== $to) {
            return [];
        }

        $says = $one->says;
        $answered = static fn (string ...$fields): bool => array_filter($fields, static fn (string $field): bool => ! isset($says[$field]['state'])) === [];
        $version = $this->version($one);
        $today = $this->clock->today($who->company)->toDateString();
        $its = match ($to) {
            One::QUALIFY => ['owner' => $one->owner_id !== null, 'evidence' => $this->restsOnSomething($one)],
            One::RESEARCH => ['fit' => $one->why_us !== [] || $answered('fit'), 'review_day' => $one->next_review_on !== null && $one->next_review_on->toDateString() >= $today, 'nothing_left_out' => $this->isNotLeftOut($one, $who)],
            One::EVALUATE => ['demand' => $answered('demand'), 'competition' => $answered('competition')],
            One::SIMULATE => ['capability' => $answered('capability', 'effort'), 'money' => $answered('value', 'cost'), 'risks' => $answered('risks'), 'law' => $this->lawWasRead($one, $who)],
            One::PLAN => ['alternatives' => $answered('alternatives'), 'paper' => $version !== null && ($version->figures['alternatives'] ?? []) !== []],
            One::AWAITING => ['paper' => $version !== null, 'paper_in_time' => $version !== null && ! WhatAPaperShows::isOver($version, $today), 'law_stands' => $version !== null && $this->lawStands($one, $version), 'no_gaps' => $version !== null && $version->gaps === [], 'paper_budget' => ($version?->content['budget'] ?? null) !== null, 'evidence_holds' => ! in_array(EvidenceDesk::CORRECTED, $this->evidence->staleUnder($one), true), ...self::ofBoth($one, $version)],
            One::IN_PROGRESS => [
                'yes_stands' => $this->yesStands($one, $today), 'law_stands' => $version !== null && $this->lawStands($one, $version),
                'evidence_still_holds' => ! in_array(EvidenceDesk::CORRECTED, [...$this->evidence->staleUnder($one), ...$version === null ? [] : $this->evidence->staleUnder($version)], true), 'nothing_left_out' => $this->isNotLeftOut($one, $who), ...self::ofBoth($one, $version),
            ],
            One::COMPLETED => [],
            One::OUTCOME_REVIEW => ['measured' => $this->wasMeasured($one)],
            One::LEARNED => ['lesson' => $one->reviews()->whateverItNeeds()->where('round', $one->round)->where('kind', StrategyOpportunityReview::OUTCOME)->exists()],
            default => [],
        };
        $needs = ['law' => [Permissions::LEGAL_VIEW], 'law_stands' => [Permissions::LEGAL_VIEW], 'no_gaps' => [Permissions::LEGAL_VIEW, ...$version?->needs ?? [Permissions::STRATEGY_VIEW_FINANCE]]] + array_fill_keys(self::OF_THE_PAPER, $version?->needs ?? [Permissions::STRATEGY_VIEW_FINANCE]) + ['money' => [Permissions::STRATEGY_VIEW_FINANCE], 'nothing_left_out' => array_values(array_unique(array_merge([], ...array_map(static fn ($left): array => $left->needs, $who->exclusions()))))];

        return array_map(function (string $key, bool $isMet) use ($needs, $reader, $who): array {
            $isWithheld = ! Needed::holds($reader, $needs[$key] ?? [], (int) $who->company->id);

            return ['key' => $key, 'said' => Said::of('strategy_chances.conditions.'.$key), 'is_met' => $isWithheld ? null : $isMet, 'withheld' => $isWithheld];
        }, array_keys($its), $its);
    }

    /** Whether a paper was written before the party it is about was joined with another, so that it speaks of one of two. */
    public static function isOfBefore(One $one, ?StrategyPaperVersion $version): bool
    {
        return $one->party_joined_at !== null && $version?->created_at !== null && $version->created_at->lessThanOrEqualTo($one->party_joined_at);
    }

    /** @return array<string, bool> asked only where there were two */
    private static function ofBoth(One $one, ?StrategyPaperVersion $version): array
    {
        return $one->party_joined_at === null ? [] : ['written_of_today' => ! self::isOfBefore($one, $version)];
    }

    /** The newest version of the newest paper of this round. */
    public function version(One $one): ?StrategyPaperVersion
    {
        return StrategyPaperVersion::query()->whateverItNeeds()->where('legal_entity_id', $one->legal_entity_id)
            ->whereHas('paper', static fn ($papers) => $papers->whateverItNeeds()->where('opportunity_id', $one->id)->where('round', $one->round))->orderByDesc('id')->first();
    }

    /** The step whose yes this opportunity goes by in this round. */
    public static function approvedStep(One $one): ?StrategyOpportunityMove
    {
        return $one->moves()->whateverItNeeds()->where('round', $one->round)->where('state', StrategyOpportunityMove::APPROVED)->where('to_stage', One::APPROVED)->orderByDesc('id')->first();
    }

    /** The version it was given for is still the newest one, and its last day is not over. */
    public function yesStands(One $one, string $today): bool
    {
        $step = self::approvedStep($one);
        $newest = $this->version($one);

        return $step !== null && $newest !== null && (int) $step->paper_version_id === (int) $newest->id && ($step->due_on === null || $step->due_on->toDateString() >= $today);
    }

    /** The law does not forbid it, and reads as it did when the paper was written. */
    private function lawStands(One $one, StrategyPaperVersion $version): bool
    {
        $law = $this->law->standing($one);
        $kept = $one->inputs['law'] ?? [];
        // For whoever may not read the law it counts what was last read of it with nobody in between.
        [$isBlocked, $digest] = $law->state === LegalStanding::NOT_PERMITTED
            ? [($kept['value'] ?? null) === '0', $kept['digest'] ?? null] : [$law->state === LegalStanding::BLOCKED, WhatAPaperShows::digestOf($law)];

        return ! $isBlocked && $digest !== null && $digest === ($version->law['digest'] ?? null);
    }

    private function restsOnSomething(One $one): bool
    {
        return $one->signs()->whateverItNeeds()->exists() || StrategyEvidenceLink::query()->where('record_type', $one->getTable())->where('record_id', $one->id)->exists();
    }

    private function isNotLeftOut(One $one, Knowledge $who): bool
    {
        return WhyUs::leftOutBy($who, $one->country, $one->titled['en'] ?? '', $one->titled['ar'] ?? '') === null;
    }

    private function lawWasRead(One $one, Knowledge $who): bool
    {
        $state = $this->law->standing($one)->state;

        // For whoever may not read the law it counts what was last read of it with nobody in between.
        return $state === LegalStanding::NOT_PERMITTED ? isset($one->inputs['law']['value']) : ! in_array($state, [LegalStanding::NOT_RESEARCHED, LegalStanding::OFF], true);
    }

    /** At least one figure came in, or somebody wrote down that none will. */
    private function wasMeasured(One $one): bool
    {
        return $one->readings()->whateverItNeeds()->where('round', $one->round)->where('state', '!=', 'not_known')->exists()
            || $one->reviews()->whateverItNeeds()->where('round', $one->round)->exists();
    }
}
