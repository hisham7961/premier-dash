<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Legal\LegalFactKey;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something somebody said was true, from a day to a day.
 *
 * The same two clocks and four provenances as `LegalEntityFact`, for the records that have columns
 * of their own. A correction replaces a row and names what replaced it; a change of circumstances
 * ends one row the day before the next begins. Both are left out by {@see self::scopeStandingOn()},
 * and neither is deleted, because an answer given last year rests on them.
 */
trait DatedStatement
{
    public function initializeDatedStatement(): void
    {
        $this->mergeCasts([
            'effective_from' => 'date',
            'effective_to' => 'date',
            'recorded_at' => 'datetime',
            'verified_at' => 'datetime',
            'confidence' => 'decimal:4',
        ]);
    }

    /**
     * The columns that say what a statement is about, where only one may stand on any day.
     *
     * Empty where several may stand side by side, and then a correction names the one it replaces.
     *
     * @return list<string>
     */
    public function oneStandsFor(): array
    {
        return [];
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** What may be worked from: anything but a model's proposal that nobody has accepted. */
    public function scopeAuthoritative(Builder $query): Builder
    {
        return $query->whereIn($this->qualifyColumn('provenance'), LegalFactKey::AUTHORITATIVE);
    }

    /** What held on a day and has not been corrected since. */
    public function scopeStandingOn(Builder $query, CarbonImmutable|string $date): Builder
    {
        $day = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return $query
            ->whereNull($this->qualifyColumn('superseded_by_id'))
            ->whereDate($this->qualifyColumn('effective_from'), '<=', $day)
            ->where(fn (Builder $q): Builder => $q
                ->whereNull($this->qualifyColumn('effective_to'))
                ->orWhereDate($this->qualifyColumn('effective_to'), '>=', $day));
    }

    public function isConfirmed(): bool
    {
        return $this->provenance === LegalFactKey::VERIFIED;
    }

    public function isProposal(): bool
    {
        return $this->provenance === LegalFactKey::AI_PROPOSED;
    }

    /**
     * Who says so and for how long, the same five fields for every record of this shape.
     *
     * @return array{provenance: string, is_confirmed: bool, effective_from: string|null, effective_to: string|null, source_note: string|null}
     */
    public function provenanceBlock(): array
    {
        return [
            'provenance' => (string) $this->provenance,
            'is_confirmed' => $this->isConfirmed(),
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
            'source_note' => $this->source_note,
        ];
    }
}
