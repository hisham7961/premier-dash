<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Money\Money;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\Approval;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyPaper;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The yes a step of an opportunity takes: where money or something outside begins, and where a feasibility paper is
 * agreed to. It is given for one step with one version of the paper, and for nothing that was written after it.
 */
final readonly class StageApproval implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'strategy_opportunity_moves';

    public function __construct(
        private ApprovalGate $gate, private StagesOfAnOpportunity $stages, private ChanceScore $score, private EvidenceDesk $evidence, private LawOfThePlace $law, private CompanyKnowledge $knowledge, private EntityClock $clock,
    ) {}

    /**
     * Asks for it. Whoever calls this holds the opportunity in a transaction, and takes the step back where something
     * is in the way.
     *
     * @return list<string>
     */
    public function ask(StrategyOpportunityMove $step, User $by): array
    {
        [$request, $problems] = $this->gate->request(
            ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE, $by, $this->whatIsApproved($step)->payload(), legalEntityId: (int) $step->legal_entity_id,
            subjectType: self::TABLE, subjectId: (int) $step->id, subjectVersion: (string) ($step->asked['paper_version'] ?? $step->id), note: $step->because,
        );

        if ($request !== null) {
            $step->forceFill(['approval_id' => $request->id, 'digest' => $request->payload_digest])->save();
        }

        return $problems;
    }

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyOpportunityMove::query()->when($lock, static fn ($steps) => $steps->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        return new WhatIsApproved(
            title: (string) ($record->asked['title'] ?? ''),
            version: (int) ($record->asked['paper_version'] ?? 1),
            contentDigest: hash('sha256', json_encode([
                $record->opportunity_id, $record->round, $record->kind, $record->from_stage, $record->to_stage, $record->because, $record->is_outside, $record->paper_version_id, $record->asked['paper_digest'] ?? null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            budget: $record->budget === null ? null : Money::of($record->budget, $record->currency),
            assumptions: $record->asked['assumptions'] ?? [],
            responsibleId: $record->person_id === null ? null : (int) $record->person_id,
            until: $record->due_on?->toDateString(),
        );
    }

    public function preparers(Model $record): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter([$record->made_by, $record->paperVersion()->withoutGlobalScopes()->value('made_by')]))));
    }

    public function objections(Model $record, User $by): array
    {
        $one = StrategyOpportunity::query()->withoutGlobalScopes()->where('legal_entity_id', $record->legal_entity_id)->findOrFail($record->opportunity_id);
        $company = $one->legalEntity()->firstOrFail();
        $version = $record->paperVersion()->withoutGlobalScopes()->first();
        $its = $this->stages->version($one);
        $law = $this->law->standing($one);
        // Work begins on the yes to a paper, and what is asked for before it began rests on that yes too, so the paper
        // is asked again on the day.
        $begins = $record->from_stage === StrategyOpportunity::APPROVED;
        $under = $version ?? ($begins ? $its : null);
        $today = $this->clock->today($company)->toDateString();
        // How a paper stands is told to whoever may read it; to others only that something is lacking.
        $lacking = array_filter([
            'lacks_yes_stands' => $begins && ! $this->stages->yesStands($one, $today),
            'paper_is_out_of_date' => ! $begins && $record->kind === StrategyOpportunityMove::MANDATE && $its !== null && WhatAPaperShows::isOver($its, $today),
            'written_before_it_changed' => StagesOfAnOpportunity::isOfBefore($one, $under),
        ]);
        $mayReadIt = $its === null || $this->score->mayRead($by, (int) $company->id, $its->needs);

        return array_keys(array_filter([
            'not_waiting' => $record->state !== StrategyOpportunityMove::WAITING || $record->round !== $one->round,
            'part_not_shown' => $law->state === LegalStanding::NOT_PERMITTED || ! $this->score->mayRead($by, (int) $company->id, array_values(array_unique([...$one->needs, ...$record->needs, ...$version?->needs ?? []]))),
            'written_on_an_older_one' => $version !== null && ((int) $its?->id !== (int) $version->id || PaperDesk::digest($version, (int) $version->version) !== $version->digest),
            ...($mayReadIt ? $lacking : ['lacks_something_not_shown' => $lacking !== []]),
            'something_is_lacking' => $version !== null && $version->gaps !== [],
            'law_blocks_it' => $law->state === LegalStanding::BLOCKED,
            'law_is_read_otherwise_now' => $under !== null && $law->state !== LegalStanding::NOT_PERMITTED && $law->state !== LegalStanding::BLOCKED && ($under->law['digest'] ?? null) !== WhatAPaperShows::digestOf($law),
            'evidence_corrected' => in_array(EvidenceDesk::CORRECTED, $under === null ? $this->evidence->staleUnder($one) : [...$this->evidence->staleUnder($one), ...$this->evidence->staleUnder($under)], true),
            'left_out_by_the_profile' => WhyUs::leftOutBy($this->knowledge->of($company), $one->country, $one->titled['en'] ?? '', $one->titled['ar'] ?? '') !== null,
            'its_day_is_over' => $record->due_on !== null && $record->due_on->toDateString() < $today,
        ]));
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        $isGiven = $decided->status === Approval::APPROVED;
        $record->forceFill(['state' => $isGiven ? StrategyOpportunityMove::APPROVED : StrategyOpportunityMove::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $one = $this->held($record);

        if ($isGiven) {
            // A mandate inside a stage moves nothing.
            $one->forceFill(['stage' => $record->to_stage, 'revision' => $one->revision + 1, 'started_on' => $record->to_stage === StrategyOpportunity::IN_PROGRESS ? $this->today($one) : $one->started_on])->save();
        } elseif ($one->stage === StrategyOpportunity::AWAITING) {
            $one->forceFill(['stage' => StrategyOpportunity::REJECTED, 'closed_at' => now(), 'revision' => $one->revision + 1])->save();
        }
    }

    /** Asked for no more, it stands where it stood. */
    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $record->forceFill(['state' => StrategyOpportunityMove::WITHDRAWN, 'decided_by' => $by?->id, 'decided_at' => now()])->save();
        $one = $this->held($record);

        if ($one->stage === StrategyOpportunity::AWAITING) {
            $one->forceFill(['stage' => StrategyOpportunity::PLAN, 'revision' => $one->revision + 1])->save();
        }
    }

    /**
     * What somebody answers for, kept with the step: the name in their language and the words the figures rest on.
     *
     * @return array<string, mixed>
     */
    public static function asked(StrategyOpportunity $one, ?StrategyPaper $paper, ?object $version, string $locale): array
    {
        return array_filter([
            'title' => mb_substr($paper === null ? ($one->titled[$locale] ?? $one->titled['en']) : $paper->name, 0, 250),
            'paper_version' => $version?->version, 'paper_digest' => $version?->digest,
            'assumptions' => $version === null ? [] : array_values(array_filter(array_map(static fn (array $line): ?string => ($line['basis'] ?? null) === 'assumed' ? (string) ($line['name'] ?? $line['key']) : null, self::linesOf($version->content)))),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @return list<array<string, mixed>> */
    private static function linesOf(array $content): array
    {
        return array_values(array_filter($content['alternatives'], static fn (array $way): bool => $way['is_chosen'] ?? false))[0]['plan']['lines'] ?? [];
    }

    private function held(Model $record): StrategyOpportunity
    {
        return StrategyOpportunity::query()->withoutGlobalScopes()->where('legal_entity_id', $record->legal_entity_id)->lockForUpdate()->findOrFail($record->opportunity_id);
    }

    private function today(StrategyOpportunity $one): string
    {
        return $this->clock->today($one->legalEntity()->firstOrFail())->toDateString();
    }
}
