<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Exactly which words were in force, and when.
 *
 * Once `status` reaches `accepted` the content of this row is frozen — not by convention but by a
 * database trigger, `legal_source_versions_accepted_is_frozen`, which raises on any change to the
 * text, either digest, the dates, the translation, the interpretation, the reviewer or the
 * provenance. How far it was checked moves only behind a {@see LegalTextComparison} somebody
 * recorded. Deleting an accepted row raises too. §30 forbids "silent retroactive rewriting of
 * prior filings or decisions", and a rule that cites a version has to be able to trust that the
 * words have not moved under it.
 *
 * What a frozen row may still do is take its place in the chain: `status` and `superseded_by_id`
 * stay writable, because a version is superseded after the fact by definition. The way to change an
 * accepted version is to record a new one that supersedes it, which is what §8's "historical
 * versions" asks for.
 *
 * Two clocks, kept apart as §8 requires. `published_on`, `effective_from` and `effective_to` are
 * when the law speaks; `retrieved_at` and `recorded_at` are when this platform learned it. §9
 * depends on the separation: an obligation filed under an earlier version stays filed under it, and
 * that is only answerable if "what did the law say then" and "what did we know then" are separate
 * questions.
 */
class LegalSourceVersion extends Model
{
    use HasFactory;

    public const DRAFT = 'draft';

    public const PENDING_REVIEW = 'pending_review';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const SUPERSEDED = 'superseded';

    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::DRAFT, self::PENDING_REVIEW, self::ACCEPTED,
        self::REJECTED, self::SUPERSEDED, self::WITHDRAWN,
    ];

    /** The statuses whose content the database has frozen. */
    public const FROZEN = [self::ACCEPTED];

    /** The statuses a rule may cite. `superseded` is included: a past filing cites a past law. */
    public const CITABLE = [self::ACCEPTED, self::SUPERSEDED];

    /** §8's amendments, repeals and future-effective changes, plus the two housekeeping kinds. */
    public const CHANGE_KINDS = [
        'initial', 'amendment', 'repeal', 'correction', 'future_effective', 'reissue',
    ];

    public const UNVERIFIED = 'unverified';

    public const MACHINE_CHECKED = 'machine_checked';

    /** Somebody held it beside the original and it is the same. */
    public const HUMAN_VERIFIED = 'human_verified';

    /** Somebody held it beside the original and it is not. */
    public const DISPUTED = 'disputed';

    public const VERIFICATION_STATES = [self::UNVERIFIED, self::MACHINE_CHECKED, self::HUMAN_VERIFIED, self::DISPUTED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_on' => 'date',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'retrieved_at' => 'datetime',
            'recorded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'superseded_at' => 'immutable_datetime',
            // A string, not a float: it is compared against a stored value and written back.
            'confidence' => 'decimal:3',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    /** The kept copy its words were taken from, which says how they arrived. */
    public function text(): BelongsTo
    {
        return $this->belongsTo(LegalSourceText::class, 'legal_source_text_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return HasMany<LegalTextComparison, $this> every time somebody held it beside the original */
    public function comparisons(): HasMany
    {
        return $this->hasMany(LegalTextComparison::class);
    }

    /** @return HasOne<LegalTextComparison, $this> the one that says how it stands */
    public function lastComparison(): HasOne
    {
        return $this->hasOne(LegalTextComparison::class)->latestOfMany();
    }

    /**
     * The texts a rule may rest on: compared by a person with the original and the same, and, where
     * the source is not an authority's own, with the official place named.
     *
     * The database decides it, by the function its own triggers ask before a rule enters into force.
     *
     * @param  Builder<LegalSourceVersion>  $query
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->whereRaw('premier_text_is_verified('.$this->getTable().'.id)');
    }

    /** @param  Builder<LegalSourceVersion>  $query */
    public function scopeNotVerified(Builder $query): Builder
    {
        return $query->whereRaw('not premier_text_is_verified('.$this->getTable().'.id)');
    }

    /** Whether the database has frozen this row's content. */
    public function isFrozen(): bool
    {
        return in_array($this->status, self::FROZEN, true);
    }

    /**
     * Whether a rule or an obligation may cite this version.
     *
     * A superseded version is citable on purpose. A filing made in 2026 cites the law of 2026, and
     * §9 requires that obligations "already filed under historical versions" be preserved — which is
     * impossible if the version they named stops being quotable the moment it is replaced.
     */
    public function isCitable(): bool
    {
        return in_array($this->status, self::CITABLE, true);
    }

    /**
     * Whether this version speaks on a given date, by the legal clock alone.
     *
     * An open `effective_from` means the date it starts is unresearched, not that it starts at the
     * beginning of time — so this answers false rather than guessing. §1 forbids inventing a
     * deadline, and inventing a start date is the same mistake one step earlier.
     */
    public function spokeOn(string $date): bool
    {
        if ($this->effective_from === null) {
            return false;
        }

        if ($this->effective_from->toDateString() > $date) {
            return false;
        }

        return $this->effective_to === null || $this->effective_to->toDateString() >= $date;
    }

    /** Versions in force on a date, newest effective date first. */
    public function scopeInForceOn(Builder $query, string $date): Builder
    {
        return $query
            ->whereIn('status', self::CITABLE)
            ->whereNotNull('effective_from')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q
                ->whereNull('effective_to')
                ->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('effective_from');
    }
}
