<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One topic of one jurisdiction's law, as this platform holds it.
 *
 * §6 asks for "versioned country compliance packs", and the unit that makes that workable is the
 * *topic*, not the country: the UAE's corporate tax moves on its own schedule and its own evidence,
 * and a pack keyed only by country would make every VAT correction a new version of everything
 * anybody had reviewed. So the identity is `(jurisdiction, topic, test_only)`.
 *
 * `test_only` is part of that identity on purpose. §33's M2 acceptance distinguishes "synthetic rules
 * tested" from "real rules have official evidence and approval status", and the way those two stay
 * distinguishable is that a synthetic pack cannot become a real one — there is no flag to flip, only
 * a different row, and the citation trigger exempts synthetic packs precisely because they have no
 * official text behind them to cite.
 *
 * The pack itself holds no law. What is in force lives in {@see CountryPackVersion}, and what it says
 * lives in the rules beneath that version — so a reader asking "what does this platform believe about
 * UAE VAT" is always asking about a version, which has a status, a clock and an approval.
 */
class CountryPack extends Model
{
    use HasFactory;

    /**
     * The topics a pack may cover, matching `country_packs_topic_known` in the migration.
     *
     * Closed, because a topic is what a reviewer is qualified *for* — §29 gives rule approval to a
     * qualified reviewer, and "qualified" is meaningless against free text.
     */
    public const TOPICS = [
        'corporate_tax', 'value_added_tax', 'sales_tax', 'withholding_tax', 'payroll_and_social',
        'customs_and_trade', 'company_formation', 'licensing', 'accounting_and_audit',
        'governance_and_filings', 'employment', 'sector_specific', 'data_and_privacy', 'penalties',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['test_only' => 'boolean'];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CountryPackVersion::class);
    }

    /** The one version in force, if there is one. */
    public function activeVersion(): ?CountryPackVersion
    {
        /** @var CountryPackVersion|null $version */
        $version = $this->versions()->where('status', CountryPackVersion::ACTIVE)->first();

        return $version;
    }

    /**
     * Packs that carry real law.
     *
     * The default for every reader-facing query. A synthetic pack exists to prove the engine works
     * and has no official evidence behind it, so showing one beside real obligations would be exactly
     * the confusion §1 forbids — a fabricated obligation that nobody fabricated on purpose.
     */
    public function scopeReal(Builder $query): Builder
    {
        return $query->where('test_only', false);
    }

    public function scopeSynthetic(Builder $query): Builder
    {
        return $query->where('test_only', true);
    }

    public function isSynthetic(): bool
    {
        return $this->test_only === true;
    }

    /** The notes a curator left about scope or known gaps. Free text, shown to reviewers only. */
    public function hasNotes(): bool
    {
        return is_string($this->notes) && trim($this->notes) !== '';
    }
}
