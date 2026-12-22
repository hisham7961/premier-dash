<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What this platform believed about one topic of one jurisdiction, and when it believed it.
 *
 * A version is the unit §6 asks to be versioned and §29 asks to be approved. Only one may be `active`
 * per pack, enforced by a partial unique index rather than by application code, because "two live
 * versions of UAE VAT" is the kind of state that produces two different answers to one question and
 * no way to say which was right.
 *
 * ## Activation is not a status change
 *
 * `country_pack_versions_active_is_approved` requires that an active row name an approval, an
 * activator and the moment of activation. There is deliberately no path from draft to active that
 * does not pass through the shared approval gate — §29 lists `country_pack.publish` as an approved
 * operation, and a database constraint is what stops a well-meaning backfill or a
 * console command from publishing law on nobody's authority.
 *
 * ## Two clocks, as §8 requires
 *
 * `published_on`, `effective_from` and `effective_to` are the law's clock: when the authority
 * published, and the span over which it speaks. `recorded_at`, `reviewed_at`, `activated_at` and
 * `withdrawn_at` are this platform's: when we learned, checked, trusted and stopped trusting it. An
 * obligation filed last year was filed under what the law said then, and answering that needs both
 * clocks kept apart.
 *
 * @see LegalRuleVersion for the rules a version carries.
 */
class CountryPackVersion extends Model
{
    use HasFactory;

    /** Nothing has been gathered yet beyond the decision to cover this topic. */
    public const RESEARCHED = 'researched';

    public const DRAFT = 'draft';

    public const VERIFIED = 'verified';

    public const REVIEWED = 'reviewed';

    /** In force: the one version a reader's answer comes from. */
    public const ACTIVE = 'active';

    public const SUPERSEDED = 'superseded';

    /** The law exists but this platform could not obtain it. */
    public const UNAVAILABLE = 'unavailable';

    /** A decision not to cover it, which is an answer rather than a gap. */
    public const UNSUPPORTED = 'unsupported';

    /**
     * The same eight words `Jurisdiction::COVERAGE` uses.
     *
     * Shared on purpose: a jurisdiction's coverage is a summary of its packs' versions, and two
     * vocabularies would make that summary a translation nobody could audit.
     */
    public const STATUSES = [
        self::RESEARCHED, self::DRAFT, self::VERIFIED, self::REVIEWED,
        self::ACTIVE, self::SUPERSEDED, self::UNAVAILABLE, self::UNSUPPORTED,
    ];

    /** The statuses a reader's answer may be drawn from. A superseded version answers a past question. */
    public const READABLE = [self::ACTIVE, self::SUPERSEDED];

    /** Somebody is still writing it or reading it over. */
    public const ON_THE_WAY = [self::RESEARCHED, self::DRAFT, self::VERIFIED, self::REVIEWED];

    /** Statuses that say coverage was attempted and did not arrive. */
    public const WITHOUT_LAW = [self::UNAVAILABLE, self::UNSUPPORTED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_on' => 'date',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'reviewed_at' => 'datetime',
            'activated_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(CountryPack::class, 'country_pack_id');
    }

    public function ruleVersions(): HasMany
    {
        return $this->hasMany(LegalRuleVersion::class, 'country_pack_version_id');
    }

    /** Every time this version was tried out, the last one first. */
    public function dryRuns(): HasMany
    {
        return $this->hasMany(CountryPackDryRun::class, 'country_pack_version_id')->orderByDesc('id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by')->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /**
     * Whether an answer may be drawn from this version at all.
     *
     * Distinct from `isActive()` because a reconstruction of a past filing reads a superseded
     * version, and §30 forbids "silent retroactive rewriting of prior filings or decisions".
     */
    public function isReadable(): bool
    {
        return in_array($this->status, self::READABLE, true);
    }

    /** Why a version stopped being trusted, when somebody withdrew it. */
    public function wasWithdrawn(): bool
    {
        return $this->withdrawn_at !== null;
    }

    public function withdrawalReason(): ?string
    {
        return is_string($this->withdrawal_reason) && $this->withdrawal_reason !== ''
            ? $this->withdrawal_reason
            : null;
    }

    /**
     * Whether this version speaks on a date, by the legal clock alone.
     *
     * An open `effective_from` answers false rather than guessing, for the reason
     * `LegalSourceVersion::spokeOn()` does: an unresearched start date is not the beginning of time,
     * and §1 forbids inventing the dates an obligation turns on.
     */
    public function spokeOn(string $date): bool
    {
        if ($this->effective_from === null || $this->effective_from->toDateString() > $date) {
            return false;
        }

        return $this->effective_to === null || $this->effective_to->toDateString() >= $date;
    }

    /** The summary a reader sees, in their language, or null where nobody has written one. */
    public function summaryIn(string $locale): ?string
    {
        $text = $locale === 'ar' ? $this->summary_ar : $this->summary;

        return is_string($text) && $text !== '' ? $text : null;
    }

    /** Versions in force on a date, newest effective date first. */
    public function scopeInForceOn(Builder $query, string $date): Builder
    {
        return $query
            ->whereIn('status', self::READABLE)
            ->whereNotNull('effective_from')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q
                ->whereNull('effective_to')
                ->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('effective_from');
    }
}
