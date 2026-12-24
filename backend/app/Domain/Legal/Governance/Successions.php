<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Profile\Statement;
use App\Models\LegalEntity;
use App\Models\LegalEntitySuccession;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One company's business passing to another.
 *
 * It takes somebody who reaches both, since it says something about each. Price, parties and
 * conditions stay in the decision, which is protected; this names the two companies, the day and
 * how it was done. Neither company's record moves: what the later one holds from now on is recorded
 * on it as any other fact is.
 */
final class Successions
{
    public function __construct(private readonly LegalEntityContext $entities) {}

    /**
     * @param  array<string, mixed>  $input  predecessor_id or successor_id, structure, effective_on, caused_by_act_id
     * @return array{0: ?LegalEntitySuccession, 1: list<string>}
     */
    public function record(int $entityId, array $input, User $by): array
    {
        $entity = $this->entities->allows($entityId) ? LegalEntity::query()->find($entityId) : null;

        if (! $entity instanceof LegalEntity) {
            return [null, ['unknown:legal_entity']];
        }

        $id = static fn (string $field): ?int => is_numeric($input[$field] ?? null) ? (int) $input[$field] : null;
        $other = $id('predecessor_id') ?? $id('successor_id');
        $side = $id('predecessor_id') === null ? 'successor_id' : 'predecessor_id';
        $on = is_string($input['effective_on'] ?? null) ? trim($input['effective_on']) : '';
        $structure = is_string($input['structure'] ?? null) ? $input['structure'] : '';
        [$from, $to] = $side === 'successor_id' ? [$entityId, $other] : [$other, $entityId];

        $problems = array_values(array_filter([
            match (true) {
                $id('predecessor_id') !== null && $id('successor_id') !== null => 'one_or_the_other:successor_id',
                $other === null => 'missing:successor_id',
                $other === $entityId => 'the_same_company:'.$side,
                ! $this->entities->allows($other) || ! LegalEntity::query()->whereKey($other)->exists() => 'unknown:'.$side,
                default => null,
            },
            in_array($structure, ActField::STRUCTURES, true) ? null : 'unknown:structure',
            match (true) {
                $on === '' => 'missing:effective_on',
                ! Statement::isDate($on) => 'not_a_date:effective_on',
                (new EntityClock)->isYetToCome($entity, $on) => 'not_yet:effective_on',
                default => null,
            },
        ]));

        if ($problems !== [] || $from === null || $to === null) {
            return [null, $problems];
        }

        // Either company can have decided it, and the decision is named with the one it belongs to.
        $act = $id('caused_by_act_id') === null ? null
            : LegalGovernanceAct::query()->whereIn('legal_entity_id', [$from, $to])->whereKey($id('caused_by_act_id'))->first();
        $problem = match (true) {
            $id('caused_by_act_id') === null => 'needs_a_decision:caused_by_act_id',
            $act === null => 'unknown:caused_by_act_id',
            $act->kind !== GovernanceActKind::REORGANISATION => 'that_decision_cannot_cause_this:caused_by_act_id',
            $act->record_state !== LegalGovernanceAct::RECORDED || $act->superseded_by_act_id !== null => 'act_is_not_recorded:caused_by_act_id',
            ($act->particulars['structure'] ?? $structure) !== $structure => 'not_what_was_decided:structure',
            $act->decided_on !== null && $on < $act->decided_on->toDateString() => 'before_it_was_decided:effective_on',
            default => null,
        };

        if ($problem !== null || $act === null) {
            return [null, [$problem ?? 'unknown:caused_by_act_id']];
        }

        return DB::transaction(static function () use ($from, $to, $structure, $on, $act, $by): array {
            // One at a time for this company, so that two people saying it at once say it once.
            LegalEntity::query()->whereKey($from)->lockForUpdate()->first();
            $standing = LegalEntitySuccession::query()->standing()->where('legal_entity_id', $from);

            $problem = match (true) {
                (clone $standing)->where('successor_id', $to)->where('legal_governance_act_id', $act->id)->exists() => 'already_recorded:successor_id',
                // A company absorbed by one is not there for another to absorb.
                $structure === 'merger_by_absorption' && (clone $standing)->where('structure', $structure)->exists() => 'it_was_already_absorbed:successor_id',
                self::follows($to, $from) => 'they_would_follow_each_other:successor_id',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            /** @var LegalEntitySuccession $succession */
            $succession = LegalEntitySuccession::query()->create([
                'legal_entity_id' => $from, 'successor_id' => $to, 'structure' => $structure, 'effective_on' => $on,
                'legal_governance_act_id' => $act->id, 'act_entity_id' => $act->legal_entity_id,
                'recorded_by' => $by->id, 'recorded_at' => now(),
            ]);

            return [$succession->refresh(), []];
        });
    }

    /**
     * The link was a mistake. The row stays, with the reason.
     *
     * @return array{0: ?LegalEntitySuccession, 1: list<string>}
     */
    public function withdraw(int $entityId, int $successionId, ?string $reason, User $by): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        $row = LegalEntitySuccession::query()
            ->where(static fn ($mine) => $mine->where('legal_entity_id', $entityId)->orWhere('successor_id', $entityId))
            ->whereKey($successionId)->first();
        $problems = match (true) {
            $row === null => ['unknown:record'],
            $row->withdrawn_at !== null => ['already_withdrawn:reason'],
            $reason === null || trim($reason) === '' => ['missing:reason'],
            // It says something about both, so it takes somebody who reaches both to unsay it.
            ! $this->entities->allows((int) $row->successor_id) => ['unknown:successor_id'],
            default => [],
        };

        if ($problems !== [] || $row === null) {
            return [null, $problems];
        }

        $row->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawal_reason' => trim((string) $reason)])->save();

        return [$row->refresh(), []];
    }

    /** Whether one company's business already went, through however many hands, to another. */
    private static function follows(int $from, int $to): bool
    {
        $seen = [];
        $next = [$from];

        while ($next !== []) {
            $seen = [...$seen, ...$next];
            $next = LegalEntitySuccession::query()->standing()->whereIn('legal_entity_id', $next)->pluck('successor_id')
                ->map(static fn (mixed $id): int => (int) $id)->reject(static fn (int $id): bool => in_array($id, $seen, true))->unique()->values()->all();

            if (in_array($to, $next, true)) {
                return true;
            }
        }

        return false;
    }
}
