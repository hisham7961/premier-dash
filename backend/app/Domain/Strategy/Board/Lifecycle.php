<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Said;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionStep;
use App\Models\User;

/** The one place where a decision goes from one state to another, checked, and written down with who did it. */
final readonly class Lifecycle
{
    private const LEADS_TO = [
        StrategyDecision::OPEN => [StrategyDecision::DRAFT, StrategyDecision::DEFERRED, StrategyDecision::CLOSED],
        StrategyDecision::DRAFT => [StrategyDecision::UNDER_REVIEW, StrategyDecision::DEFERRED, StrategyDecision::CLOSED],
        StrategyDecision::UNDER_REVIEW => [StrategyDecision::DRAFT, StrategyDecision::AWAITING_APPROVAL, StrategyDecision::DEFERRED, StrategyDecision::CLOSED],
        StrategyDecision::AWAITING_APPROVAL => [StrategyDecision::APPROVED, StrategyDecision::REJECTED, StrategyDecision::UNDER_REVIEW, StrategyDecision::REOPENED],
        StrategyDecision::APPROVED => [StrategyDecision::IN_PROGRESS, StrategyDecision::REOPENED, StrategyDecision::CLOSED],
        StrategyDecision::REJECTED => [StrategyDecision::REOPENED],
        StrategyDecision::DEFERRED => [StrategyDecision::OPEN, StrategyDecision::DRAFT, StrategyDecision::UNDER_REVIEW, StrategyDecision::REOPENED, StrategyDecision::CLOSED],
        StrategyDecision::IN_PROGRESS => [StrategyDecision::CLOSED, StrategyDecision::REOPENED],
        StrategyDecision::CLOSED => [StrategyDecision::OUTCOME_MEASURED, StrategyDecision::REOPENED],
        StrategyDecision::REOPENED => [StrategyDecision::DRAFT, StrategyDecision::UNDER_REVIEW, StrategyDecision::DEFERRED, StrategyDecision::CLOSED],
        StrategyDecision::OUTCOME_MEASURED => [StrategyDecision::REOPENED],
    ];

    public function __construct(private AuditLogger $audit) {}

    public static function leadsTo(StrategyDecision $decision, string $to): bool
    {
        return in_array($to, self::LEADS_TO[$decision->state], true);
    }

    /**
     * In a transaction, on a row that is locked, after the caller asked {@see self::leadsTo()}.
     *
     * @param  array<string, mixed>  $with  what stands in the sentence of the step
     * @param  array<string, mixed>  $set  what else changes on the decision
     */
    public function move(StrategyDecision $decision, string $to, string $step, ?User $by, ?int $version = null, ?string $note = null, array $with = [], array $set = []): void
    {
        $from = $decision->state;

        if (! self::leadsTo($decision, $to)) {
            throw new \LogicException("A decision goes from '{$from}' to '{$to}' in no way.");
        }

        $isDeferred = $to === StrategyDecision::DEFERRED;
        $decision->forceFill([
            'state_before' => $isDeferred ? $from : null, 'deferred_until' => $isDeferred ? $decision->deferred_until : null, ...$set, 'state' => $to,
        ])->save();
        self::step($decision, $step, $by, $version, $note, $with, $from, $to);
        $this->audit->log('strategy.decision.moved', $decision, ['before' => ['state' => $from], 'after' => ['state' => $to]], ['step' => $step, 'version' => $version], actor: $by);
    }

    /** Something that happened to it and left its state as it was. @param  array<string, mixed>  $with */
    public static function step(StrategyDecision $decision, string $step, ?User $by, ?int $version = null, ?string $note = null, array $with = [], ?string $from = null, ?string $to = null): void
    {
        StrategyDecisionStep::query()->create([
            'legal_entity_id' => $decision->legal_entity_id, 'decision_id' => $decision->id, 'version' => $version, 'step' => $step, 'from_state' => $from, 'to_state' => $to,
            'with' => array_map(static fn (mixed $one): mixed => $one instanceof Said ? $one->toKept() : $one, $with), 'note' => $note, 'by_id' => $by?->id, 'needs' => $decision->needs ?? [],
        ]);
    }

    /** Read anew and held until the transaction ends. */
    public static function hold(StrategyDecision $decision): StrategyDecision
    {
        return StrategyDecision::query()->whateverItNeeds()->lockForUpdate()->findOrFail($decision->id);
    }
}
