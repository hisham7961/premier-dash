<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One potential sanctions match, awaiting a named person — V4 §24 (R24.11).
 *
 * ## The platform reaches no conclusion, and the guarantee is an absence
 *
 * R24.11: *"the system must publish no definitive identity conclusion of its own."* There is no
 * `is_match` column, no auto-cleared state and no threshold that promotes a similarity into a
 * decision. `similarity` is how alike two strings are and nothing reads it as a verdict; the
 * adjudication is `pending` until a person decides it, says why, and is recorded as having done
 * so.
 *
 * ## `inconclusive` is a decision and is not a clearance
 *
 * A reviewer who looked and could not tell has adjudicated the match. What they have not done is
 * clear it. {@see SanctionsVocabulary::CLEARED} therefore holds one value, for the same reason
 * {@see RiskVocabulary::IMPOSED_BASES} does: a set somebody later widens is
 * how an unresolved match ends up inside a clean count.
 */
class SanctionsPotentialMatch extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'matched_on' => 'array',
            'similarity' => 'decimal:4',
            'decided_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(SanctionsScreeningRun::class, 'sanctions_screening_run_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** Whether a named person has decided this match either way. */
    public function isAdjudicated(): bool
    {
        return in_array((string) $this->adjudication, SanctionsVocabulary::DECIDED, true);
    }

    /** Whether a person decided this is not the listed party. Never true of `inconclusive`. */
    public function isCleared(): bool
    {
        return in_array((string) $this->adjudication, SanctionsVocabulary::CLEARED, true);
    }

    /**
     * The matches nobody has looked at yet.
     *
     * @param  Builder<SanctionsPotentialMatch>  $query
     * @return Builder<SanctionsPotentialMatch>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('adjudication', SanctionsVocabulary::PENDING);
    }
}
