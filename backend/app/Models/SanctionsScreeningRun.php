<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One sanctions screening, and what it actually amounted to — V4 §24 (R24.10).
 *
 * ## This row cannot say "clear"
 *
 * There is no such column and no such outcome. `outcome` is blocked, stale or completed, and
 * `potential_matches` is NULL on the first two rather than zero — a count of nought on a run that
 * never reached a list is the precise shape of a clean bill issued by nobody, and it is the figure
 * a reader would act on.
 *
 * `completed` means a dated list was really searched. Whether anything was found is the count
 * beside it. A caller asking "is this party clear" has to read both, which is the point: the
 * question has no one-column answer.
 *
 * ## The subject's name is sensitive and is masked in the presenter
 *
 * `subject_label` is a natural person's name. §32's privacy-by-default rule keeps raw sensitive
 * values out of ordinary API responses, so the presenter masks it without
 * `legal.view_sensitive_parties` exactly as a shareholding is masked — the run, its list and its
 * outcome stay visible, because whether a screening happened is not itself sensitive.
 */
class SanctionsScreeningRun extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'potential_matches' => 'integer',
            'ran_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function listVersion(): BelongsTo
    {
        return $this->belongsTo(SanctionsListVersion::class, 'sanctions_list_version_id');
    }

    /** The dated fact naming the party screened, where the subject is one of the entity's own. */
    public function subjectFact(): BelongsTo
    {
        return $this->belongsTo(LegalEntityFact::class, 'subject_fact_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(SanctionsPotentialMatch::class, 'sanctions_screening_run_id');
    }

    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ran_by')->withTrashed();
    }

    /** Whether this run really searched a dated list. */
    public function isASearch(): bool
    {
        return SanctionsVocabulary::isASearch((string) $this->outcome);
    }

    /**
     * Whether every potential match this run produced has been adjudicated by a person.
     *
     * False for a run that is not a search: there is nothing to adjudicate, and answering true
     * would make a blocked run read as a finished piece of work.
     */
    public function isFullyAdjudicated(): bool
    {
        if (! $this->isASearch()) {
            return false;
        }

        return ! $this->matches()->where('adjudication', SanctionsVocabulary::PENDING)->exists();
    }

    /**
     * The runs a figure may be drawn from — only the ones that searched something.
     *
     * A scope rather than a `where` at each call site, for the reason `LegalRisk::stillOpen()` is
     * one: the register, the control tower and the module surface all ask it, and two spellings of
     * "this one counts" is how a blocked run eventually lands inside a clean total.
     *
     * @param  Builder<SanctionsScreeningRun>  $query
     * @return Builder<SanctionsScreeningRun>
     */
    public function scopeSearched(Builder $query): Builder
    {
        return $query->where('outcome', SanctionsVocabulary::COMPLETED);
    }

    /**
     * The runs that reached no usable list — blocked or stale.
     *
     * Listed, never hidden: §4 forbids a clean bill reached by omission, so a reader sees that
     * eleven parties were screened against nothing as plainly as they would see eleven matches.
     *
     * @param  Builder<SanctionsScreeningRun>  $query
     * @return Builder<SanctionsScreeningRun>
     */
    public function scopeNotSearched(Builder $query): Builder
    {
        return $query->whereIn('outcome', SanctionsVocabulary::NOT_A_SEARCH);
    }
}
