<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\SourceRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One look at a legal source, and what came back.
 *
 * §8's "change monitoring" and "monitor source outages/staleness", written down as history rather
 * than as the five mutable columns on `legal_sources` that summarise it. Written only by
 * {@see SourceRegistry::recordFetch()}.
 *
 * **Not company-scoped**, for the reason {@see LegalSource} is not: what a public gazette served, and
 * when, is public knowledge about a country. There is deliberately no actor column — a scheduled
 * check has no actor.
 *
 * ## `changed` is three-valued and must stay that way
 *
 * `true` — the normalised text differs from the version it was compared against. A *candidate*
 * amendment; §7 and §29 put the reading in front of a person, so nothing follows from this on its own.
 *
 * `false` — fetched, compared, and the same.
 *
 * `null` — this check could not answer the question. Nothing was fetched, or there is no accepted
 * version to compare against yet. §1 forbids turning an unknown into a "no", and a reader that
 * treated null as false would report a source nobody could reach as a source that had not changed.
 * {@see self::scopeAnswered()} exists so a caller has to say which of the three it means.
 */
class LegalSourceCheck extends Model
{
    /** What `outcome` reads when the fetch worked. Every other value is a {@see FetchOutcome} reason. */
    public const FETCHED = 'fetched';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'checked_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'http_status' => 'integer',
            'bytes' => 'integer',
            'redirect_hops' => 'integer',
            'changed' => 'boolean',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    public function comparedTo(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'compared_to_version_id');
    }

    /** Whether anything was actually read. */
    public function succeeded(): bool
    {
        return $this->outcome === self::FETCHED;
    }

    /**
     * Whether this check answered the "has it changed" question at all.
     *
     * Read this before reading `changed`. A caller that branches on `$check->changed` alone treats
     * the unknown as a no, which is what §1 forbids.
     */
    public function answeredTheQuestion(): bool
    {
        return $this->changed !== null;
    }

    /** A difference a person has not looked at yet. §8's review queue. */
    public function needsReview(): bool
    {
        return $this->changed === true && $this->reviewed_at === null;
    }

    /** Checks that answered the question, either way. Never use `where('changed', false)` instead. */
    public function scopeAnswered(Builder $query): Builder
    {
        return $query->whereNotNull('changed');
    }

    /** Differences nobody has looked at yet. The partial index is built for exactly this. */
    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->where('changed', true)->whereNull('reviewed_at');
    }
}
