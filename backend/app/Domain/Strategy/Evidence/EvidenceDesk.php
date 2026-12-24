<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Evidence;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyEvidenceSighting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
    /** Something newer says what it said differently. */
    public const CORRECTED = 'corrected';

    /** The day until which it was thought to hold has passed for the company. */
    public const OUT_OF_DATE = 'out_of_date';

    /** More would be a circle. */
    private const MOST_CORRECTIONS = 50;

    public function __construct(private EntityClock $clock, private Changes $changes) {}

    /**
     * The same evidence kept twice is one row: the second time gives the first one back, and that it was seen
     * again is kept beside it. A correction stands until somebody names it as what they correct.
     */
    public function keep(LegalEntity $company, EvidenceDraft $draft): StrategyEvidence
    {
        $corrects = $draft->supersedes;

        if ($corrects !== null && ! $this->ofThisCompany($company)->whereKey($corrects)->exists()) {
            throw new InvalidArgumentException('What it corrects is no evidence of this company.');
        }

        $kept = $this->ofThisCompany($company)->createOrFirst(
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

        if (! $kept->wasRecentlyCreated) {
            $kept = $corrects === null ? $this->whatSaysSoNow($company, $kept, $draft) : $kept;
            $this->sawAgain($kept, $draft);
        }

        if ($corrects !== null && $kept->wasRecentlyCreated) {
            $this->changes->tell($company, new Change(Change::EVIDENCE, now()->toDateTimeImmutable(), $kept->getTable(), $corrects, $this->kindsOfRecordOn($company, $corrects)));
        }

        return $kept;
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

    /** What one record rests on, another rests on from now on as well: two that turned out to be one. */
    public function carryOver(Model $from, Model $to): void
    {
        $links = StrategyEvidenceLink::query()->with(['evidence' => static fn ($evidence) => $evidence->whateverItNeeds()])
            ->where('legal_entity_id', $from->getAttribute('legal_entity_id'))
            ->where('record_type', $from->getTable())->where('record_id', $from->getKey())->orderBy('id')->get();

        foreach ($links as $link) {
            $this->attach($to, $link->evidence, $link->role);
        }
    }

    /** What a record rests on, for one reader: a row for each thing a piece of evidence is to it. */
    public function of(Model $record, User $reader): EvidenceRead
    {
        $roles = StrategyEvidenceLink::query()
            ->where('legal_entity_id', $record->getAttribute('legal_entity_id'))
            ->where('record_type', $record->getTable())
            ->where('record_id', $record->getKey())
            ->orderBy('id')->get(['strategy_evidence_id', 'role'])->groupBy('strategy_evidence_id');

        $all = self::asLastSeen(StrategyEvidence::query()->whateverItNeeds()->whereKey($roles->keys())->get());
        $stale = $this->whyStale($all);
        $open = $all->filter(static fn (StrategyEvidence $one): bool => self::mayRead($reader, $one));
        $rows = $open->sortBy([['observed_at', 'desc'], ['id', 'desc']])->flatMap(static fn (StrategyEvidence $one): array => $roles[$one->id]
            ->map(static fn (StrategyEvidenceLink $link): StrategyEvidence => (clone $one)->setAttribute('role', $link->role)->setAttribute('stale', $stale[$one->id] ?? null))->all());

        return new EvidenceRead($rows->values(), $open->count() !== $all->count());
    }

    /**
     * The same for pieces that are named by number, as the version of a profile names them.
     *
     * @param  list<int>  $ids
     */
    public function among(LegalEntity $company, array $ids, User $reader): EvidenceRead
    {
        $all = StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereKey($ids)->orderByDesc('observed_at')->orderByDesc('id')->get();
        $stale = $this->whyStale($all);
        $rows = $all->filter(static fn (StrategyEvidence $one): bool => self::mayRead($reader, $one))
            ->each(static fn (StrategyEvidence $one) => $one->setAttribute('role', EvidenceKind::SUPPORTS)->setAttribute('stale', $stale[$one->id] ?? null))->values();

        return new EvidenceRead($rows, $rows->count() !== $all->count());
    }

    /**
     * What a record rests on that no longer holds, and why: then its conclusion has to be looked at again.
     * It says how it stands and nothing of what it says, so it is told to whoever may see the record.
     *
     * @return array<int, string> `corrected` or `out_of_date`, by the number of the evidence
     */
    public function staleUnder(Model $record): array
    {
        return $this->whyStale(self::asLastSeen(StrategyEvidence::query()->whateverItNeeds()
            ->where('legal_entity_id', $record->getAttribute('legal_entity_id'))
            ->whereIn('id', StrategyEvidenceLink::query()->where('record_type', $record->getTable())->where('record_id', $record->getKey())->select('strategy_evidence_id'))
            ->get()));
    }

    /**
     * The records of one kind that rest on a piece of evidence, for whoever has to work them out again.
     *
     * @return list<int>
     */
    public function restingOn(LegalEntity $company, int $evidenceId, string $recordType): array
    {
        return StrategyEvidenceLink::query()->where('legal_entity_id', $company->id)->where('strategy_evidence_id', $evidenceId)
            ->where('record_type', $recordType)->distinct()->orderBy('record_id')->pluck('record_id')->map(intval(...))->all();
    }

    /** What was corrected, and then the correction by the same again, holds in the last row that says so. */
    private function whatSaysSoNow(LegalEntity $company, StrategyEvidence $kept, EvidenceDraft $draft): StrategyEvidence
    {
        $says = $kept;

        for ($last = $kept, $steps = 0; $last !== null && $steps < self::MOST_CORRECTIONS; $steps++) {
            $says = $last->is($kept) || $last->digest === $draft->digest((int) $last->supersedes_id) ? $last : $says;
            $last = $this->ofThisCompany($company)->where('supersedes_id', $last->id)->orderByDesc('id')->first();
        }

        return $says;
    }

    /** Once a day at most, and again on the same day only where it is known to hold for longer. */
    private function sawAgain(StrategyEvidence $kept, EvidenceDraft $draft): void
    {
        $last = self::asLastSeen(new Collection([clone $kept]))->first();
        $seen = CarbonImmutable::instance($draft->observedAt ?? now());
        $until = $last->fresh_until?->toDateString();
        $isLater = $seen->greaterThan($last->observed_at) && ! $seen->isSameDay($last->observed_at);
        $holdsLonger = $draft->freshUntil !== null && ($until === null || $draft->freshUntil > $until) && ! $seen->lessThan($last->observed_at->startOfDay());

        if ($isLater || $holdsLonger) {
            StrategyEvidenceSighting::query()->create([
                'legal_entity_id' => $kept->legal_entity_id, 'strategy_evidence_id' => $kept->id, 'observed_at' => $seen->max($last->observed_at),
                // A day somebody knew is not forgotten by one who knows none, as long as it is still to come.
                'fresh_until' => $draft->freshUntil ?? ($until !== null && $until >= $seen->toDateString() ? $until : null),
            ]);
        }
    }

    /**
     * The same rows with the day they were last seen and until when they hold since then. To be read, and not saved.
     *
     * @param  Collection<int, StrategyEvidence>  $rows
     * @return Collection<int, StrategyEvidence>
     */
    private static function asLastSeen(Collection $rows): Collection
    {
        $seen = StrategyEvidenceSighting::query()->whereIn('strategy_evidence_id', $rows->modelKeys())->orderBy('observed_at')->orderBy('id')->get()->keyBy('strategy_evidence_id');

        return $rows->each(static fn (StrategyEvidence $one): StrategyEvidence => ($last = $seen->get($one->id)) === null
            ? $one : $one->setAttribute('observed_at', $last->observed_at)->setAttribute('fresh_until', $last->fresh_until));
    }

    /** @return list<string> */
    private function kindsOfRecordOn(LegalEntity $company, int $evidenceId): array
    {
        return StrategyEvidenceLink::query()->where('legal_entity_id', $company->id)->where('strategy_evidence_id', $evidenceId)
            ->distinct()->orderBy('record_type')->pluck('record_type')->all();
    }

    /**
     * @param  Collection<int, StrategyEvidence>  $rows  of one company
     * @return array<int, string>
     */
    private function whyStale(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $company = $rows->first()->legalEntity()->firstOrFail();
        $today = $this->clock->today($company)->toDateString();
        $corrected = $this->ofThisCompany($company)->whereIn('supersedes_id', $rows->modelKeys())->pluck('supersedes_id')->flip();

        return array_filter($rows->mapWithKeys(static fn (StrategyEvidence $one): array => [(int) $one->id => match (true) {
            $corrected->has($one->id) => self::CORRECTED,
            $one->fresh_until !== null && $one->fresh_until->toDateString() < $today => self::OUT_OF_DATE,
            default => null,
        }])->all());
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
