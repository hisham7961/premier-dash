<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\LegalFactKey;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One dated fact about one legal entity. See the migration for the two clocks and the four
 * provenances, and {@see LegalFactKey} for the keys and the masking rule.
 *
 * The scopes below are the whole reason the table is shaped this way, so they are worth reading
 * together:
 *
 *  - `authoritative()` excludes `ai_proposed`. Every engine reads this. §7.
 *  - `effectiveOn()` filters on legal time, not system time. §8.
 *  - `current()` excludes superseded rows without deleting anything. §8 again: a filing made last
 *    year cites the facts that were effective then, and those rows are still here to be cited.
 */
class LegalEntityFact extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    protected $table = 'legal_entity_facts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'recorded_at' => 'datetime',
            'verified_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'confidence' => 'decimal:4',
            'cited_page' => 'integer',
            'cited_line' => 'integer',
            'rejected_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /** Who ended this fact, or took it back as recorded in error. */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }

    /** The paper that bears it out: one of the entity's own documents, linked and never copied. */
    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /** The paper this value was read off, where it was read off one. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function extraction(): BelongsTo
    {
        return $this->belongsTo(LegalDocumentExtraction::class, 'legal_document_extraction_id');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by')->withTrashed();
    }

    /**
     * Facts about the company, leaving out what its papers say about themselves.
     *
     * A certificate's number is a statement about the certificate. It has no date from which it was
     * true of the company, so it answers no as-of question, and an entity's own list of facts leaves
     * it to the document it belongs to.
     */
    public function scopeAboutTheEntity(Builder $query): Builder
    {
        return $query->whereNull('legal_document_id');
    }

    /**
     * The governance act this fact is recorded as the consequence of.
     *
     * §18 asks that ownership and decision history be preserved together, and this is the join
     * between them: a shareholding that changed because the board resolved to transfer shares names
     * the resolution that did it. Nullable, because most facts are simply recorded — somebody looked
     * at a licence and typed what it said — and inventing a decision behind every one of those would
     * be the fabrication the whole provenance design exists to prevent.
     *
     * The reference is on the fact and not on the act because one act causes many facts: a share
     * transfer moves two shareholdings and a beneficial owner. The database pins it to the same
     * entity and refuses any change to it once it is set, because a fact whose cause was reassigned
     * is a rewritten ownership history.
     */
    public function causedBy(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'caused_by_act_id');
    }

    /**
     * The facts an engine may compute from: observed, asserted or verified. Never a proposal.
     *
     * §7 draws this line and this is where it is drawn in SQL. A caller that wants to *show* a
     * proposal — the review queue does — asks for it by name with `proposals()`, which is the
     * asymmetry that makes the default safe.
     */
    public function scopeAuthoritative(Builder $query): Builder
    {
        return $query->whereIn('provenance', LegalFactKey::AUTHORITATIVE);
    }

    /** The AI's extractions, awaiting a person. Shown in a review queue, read by no engine. */
    public function scopeProposals(Builder $query): Builder
    {
        return $query->where('provenance', LegalFactKey::AI_PROPOSED);
    }

    /**
     * The facts a legal conclusion may be drawn from, for a kind of fact — §15's standard.
     *
     * `authoritative()` for most kinds; `verified` alone for the activity and market kinds, which
     * §15 names. `LegalFactKey::NEEDS_VERIFICATION` says which and why. Applied by fact key rather
     * than by the caller's own judgement, so a reader cannot reach a conclusion from a claim by
     * forgetting which standard this kind of fact is held to.
     */
    public function scopeConclusive(Builder $query, string $key): Builder
    {
        return LegalFactKey::needsVerification($key)
            ? $query->where('provenance', LegalFactKey::VERIFIED)
            : $query->authoritative();
    }

    /**
     * Facts that were true in law on a date — §8's legal-effective time, not the system clock.
     *
     * A fact entered in December and effective from March answers yes for April. That is the whole
     * difference between a platform that can say what the position was last year and one that can
     * only say what it has been told.
     *
     * A fact recorded in error was true on no date, so it answers none of them, however long ago it
     * was withdrawn. One that ended is still true of the days before it did.
     */
    public function scopeEffectiveOn(Builder $query, CarbonImmutable|string $date): Builder
    {
        $on = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return $query
            ->whereNull('withdrawn_at')
            ->whereDate('effective_from', '<=', $on)
            ->where(function (Builder $open) use ($on) {
                $open->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on);
            });
    }

    /**
     * What the record says held on a day, for an answer about that day.
     *
     * A row replaced since still held until the one after it began, and today's owner is still the owner
     * when next month's is already on record. A model's proposal that somebody has answered never held.
     */
    public function scopeStandingOn(Builder $query, CarbonImmutable|string $date): Builder
    {
        return $query->effectiveOn($date)->where(static fn (Builder $held): Builder => $held
            ->whereNull('superseded_by_id')->orWhere('provenance', '<>', LegalFactKey::AI_PROPOSED));
    }

    /** Neither replaced by another row nor taken back. What stands in the record now, whichever day it is about. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('superseded_by_id')->whereNull('withdrawn_at');
    }

    public function scopeOfKind(Builder $query, string $key): Builder
    {
        return $query->where('fact_key', $key);
    }

    public function isSensitive(): bool
    {
        return LegalFactKey::isSensitive((string) $this->fact_key);
    }

    public function isProposal(): bool
    {
        return $this->provenance === LegalFactKey::AI_PROPOSED;
    }

    /** Still what the record says: nothing replaced it and nobody took it back. */
    public function isCurrent(): bool
    {
        return $this->superseded_by_id === null && $this->withdrawn_at === null;
    }

    /**
     * The value as a reader without `legal.view_sensitive_parties` sees it.
     *
     * Masked, not omitted. §5 asks for "field-level access and masking", and the distinction
     * matters on a screen: a shareholding that is absent reads as a company with no shareholders,
     * which is a false fact; one that is masked reads as a company whose shareholders this reader
     * may not see, which is true. The keys are kept so the shape is recognisable and the count is
     * honest; the values are replaced.
     *
     * @return array<string, mixed>
     */
    public function maskedValue(): array
    {
        /** @var array<string, mixed> $value */
        $value = $this->value ?? [];

        return array_map(static fn (): string => LegalFactKey::MASK, $value);
    }
}
