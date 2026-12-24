<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One place the law comes from: an authority's site, a gazette, a government API, an uploaded PDF,
 * a reviewed expert note.
 *
 * **Not company-scoped**, for the reason `Jurisdiction` is not: §29 permits public legal knowledge
 * to be shared "without company facts", and a published law is a fact about a country rather than
 * about anybody's business. `LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private`
 * holds the boundary from the other side, so the exemption cannot be widened by adding a column.
 *
 * Registering a source is not authorising a fetch from it. `fetch_allowed` defaults to false and is
 * §8's allowlist — "a separately authorized, allowlisted read-only fetch mechanism" — and the
 * database refuses the flag on a row with no host to fetch from. Nothing in M1 fetches anything.
 */
class LegalSource extends Model
{
    use HasFactory;

    /** The nine kinds §8 names, and no tenth. */
    public const KINDS = [
        'official_website', 'tax_authority', 'ministry', 'official_gazette',
        self::GOVERNMENT_API, 'legal_pdf', 'other_official', 'user_supplied', 'expert_rule',
    ];

    /** A service that answers whoever holds its credentials, which is not a page anybody may read. */
    public const GOVERNMENT_API = 'government_api';

    /** Kinds that are published at an address, so a source of that kind names one. */
    public const PUBLISHED_ONLINE = [
        'official_website', 'tax_authority', 'ministry', 'official_gazette', self::GOVERNMENT_API, 'other_official',
    ];

    public const BY_HAND = 'by_hand';

    public const OVER_THE_NETWORK = 'network';

    public const WITH_CREDENTIALS = 'credentials';

    /** How the text of a source gets here. */
    public const ACCESS = [self::BY_HAND, self::OVER_THE_NETWORK, self::WITH_CREDENTIALS];

    /**
     * What weight a citation from here carries, per §7's hybrid intelligence.
     *
     * An authority publishing its own law is not the same kind of evidence as a consultant's note,
     * and flattening the two would let the second close an obligation as though it were the first.
     */
    public const TRUST_TIERS = ['official', 'semi_official', 'secondary', 'user_supplied', 'expert'];

    /** §8's "Monitor source outages/staleness". `not_monitored` is the honest default. */
    public const MONITORING_STATES = ['not_monitored', 'healthy', 'stale', 'unreachable', 'withdrawn'];

    /** Found by itself at a public body. It is read and watched, and nothing may be cited from it. */
    public const OBSERVED = 'observed';

    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const RETIRED = 'retired';

    public const REVIEW_STATES = [self::OBSERVED, self::PROPOSED, self::ACCEPTED, self::REJECTED, self::RETIRED];

    /** The tiers whose text may be relied on without a second source beside it. */
    public const AUTHORITATIVE_TIERS = ['official', 'semi_official'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fetch_allowed' => 'boolean',
            'text_is_permitted' => 'boolean',
            'staleness_days' => 'integer',
            'consecutive_failures' => 'integer',
            'last_checked_at' => 'datetime',
            'last_succeeded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'read_asked_at' => 'datetime',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** @return BelongsTo<User, $this> the person who reads what changes in it */
    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reader_id');
    }

    /** @return BelongsTo<User, $this> */
    public function readerNamer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reader_named_by');
    }

    /** @return BelongsTo<User, $this> whoever last asked for it to be read outside its hours */
    public function readingAsker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_asked_by')->withTrashed();
    }

    /** How it was found and what is known of it, where nobody entered it. */
    public function observation(): HasOne
    {
        return $this->hasOne(LegalObservedSource::class);
    }

    public function isObserved(): bool
    {
        return $this->review_state === self::OBSERVED;
    }

    /** @return HasMany<LegalSourceChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(LegalSourceChange::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LegalSourceVersion::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Whether its own publication is the original, so that nobody has to name another place for it. */
    public function isAuthoritative(): bool
    {
        return in_array($this->trust_tier, self::AUTHORITATIVE_TIERS, true);
    }

    /** Whether a rule may cite this source at all. A proposal has not been accepted by anybody. */
    public function isCitable(): bool
    {
        return $this->review_state === self::ACCEPTED;
    }

    /**
     * How its text gets here: brought by a person, read at its address, or not until somebody has
     * credentials for the service that holds it.
     */
    public function access(): string
    {
        return match (true) {
            $this->kind === self::GOVERNMENT_API => self::WITH_CREDENTIALS,
            (bool) $this->fetch_allowed, $this->isObserved() => self::OVER_THE_NETWORK,
            default => self::BY_HAND,
        };
    }

    /**
     * Whether this source has gone quiet for longer than it was given.
     *
     * Returns false where no staleness window was set, because "nobody decided how often this should
     * be checked" is not the same as "this is current", and reporting the second would be a claim
     * nobody made. §8 asks that outages and staleness be monitored, not assumed away.
     */
    public function isStale(): bool
    {
        if ($this->staleness_days === null || $this->last_succeeded_at === null) {
            return false;
        }

        return $this->last_succeeded_at->diffInDays(now()) > $this->staleness_days;
    }
}
