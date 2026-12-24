<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Evidence;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * What the conclusions of the center rest on, kept once for each company.
 *
 * It is only added to. A correction is a new row that names the one it corrects.
 */
final readonly class EvidenceDesk
{
    /** The same evidence kept twice is one row: the second time gives the first one back. */
    public function keep(LegalEntity $company, EvidenceDraft $draft): StrategyEvidence
    {
        $corrects = $draft->supersedes;

        if ($corrects !== null && ! $this->ofThisCompany($company)->whereKey($corrects)->exists()) {
            throw new InvalidArgumentException('What it corrects is no evidence of this company.');
        }

        return $this->ofThisCompany($company)->createOrFirst(
            ['legal_entity_id' => $company->id, 'digest' => $draft->digest()],
            [
                'kind' => $draft->kind,
                'source' => $draft->source,
                'standing' => $draft->standing,
                'said' => $draft->said?->toKept(),
                'value' => $draft->value,
                'unit' => $draft->unit,
                'currency' => $draft->currency,
                'place' => $draft->place,
                'happened_from' => $draft->happenedFrom,
                'happened_to' => $draft->happenedTo ?? $draft->happenedFrom,
                'published_on' => $draft->publishedOn,
                'fresh_until' => $draft->freshUntil,
                'observed_at' => $draft->observedAt ?? now(),
                'confidence' => $draft->confidence?->toKept(),
                'limitations' => Said::allToKept($draft->limitations),
                'needs' => $draft->needs,
                'supersedes_id' => $corrects,
            ],
        );
    }

    /** Say what a piece of evidence is to a record of the same company. */
    public function attach(Model $record, StrategyEvidence $evidence, string $role): void
    {
        if (! in_array($role, EvidenceKind::ROLES, true)) {
            throw new InvalidArgumentException("'{$role}' is nothing evidence can be to a record.");
        }

        if ((int) $record->getAttribute('legal_entity_id') !== (int) $evidence->legal_entity_id) {
            throw new LogicException('Evidence of one company says nothing about a record of another.');
        }

        StrategyEvidenceLink::query()->createOrFirst([
            'legal_entity_id' => $evidence->legal_entity_id,
            'strategy_evidence_id' => $evidence->id,
            'record_type' => $record->getTable(),
            'record_id' => $record->getKey(),
            'role' => $role,
        ]);
    }

    /** What a record rests on, for one reader. */
    public function of(Model $record, User $reader): EvidenceRead
    {
        $roles = StrategyEvidenceLink::query()
            ->where('legal_entity_id', $record->getAttribute('legal_entity_id'))
            ->where('record_type', $record->getTable())
            ->where('record_id', $record->getKey())
            ->pluck('role', 'strategy_evidence_id');

        $all = StrategyEvidence::query()->whateverItNeeds()->whereKey($roles->keys())->orderByDesc('observed_at')->orderByDesc('id')->get();
        $rows = $all->filter(static fn (StrategyEvidence $one): bool => self::mayRead($reader, $one))
            ->each(static fn (StrategyEvidence $one) => $one->setAttribute('role', $roles[$one->id]))->values();

        return new EvidenceRead($rows, $rows->count() !== $all->count());
    }

    /** @return Builder<StrategyEvidence> */
    private function ofThisCompany(LegalEntity $company): Builder
    {
        // What is kept already is found whatever whoever finds it again may read.
        return StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $company->id);
    }

    private static function mayRead(User $reader, StrategyEvidence $one): bool
    {
        foreach ($one->needs as $permission) {
            if (! CompanyAuthority::holdsForEntity($reader, $permission, (int) $one->legal_entity_id)) {
                return false;
            }
        }

        return true;
    }
}
