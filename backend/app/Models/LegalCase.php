<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One legal matter — V4 §21 R21.18.
 *
 * Six types, and they are not six severities of one thing: a violation is something the business is
 * said to have done, a claim is something it says is owed to it, an objection contests a decision
 * already made against it. {@see CaseVocabulary} holds the words and the stages each type may move
 * through.
 *
 * ## The chain, and why none of it is copied
 *
 * A case names the risks it concerns through `legal_case_risks`, and an appeal names the case it
 * contests through `contests_case_id`. Nothing here holds a copy of a penalty amount: the figure
 * lives on the risk, where §35's basis says whether an authority imposed it, and two copies of one
 * figure eventually disagree. So `contestedPenalties()` reads through the link rather than off a
 * column.
 *
 * ## Scope
 *
 * `legal_entity_id` is NOT NULL, `LegalEntityScope` filters every query, and the link table's two
 * composite foreign keys mean a case may only cite a risk of the same legal person — without which
 * a reader of one entity could read another's penalty through the chain.
 */
class LegalCase extends Model
{
    use LegalEntityScoped;

    protected $table = 'legal_cases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'filed_on' => 'date',
            'hearing_on' => 'date',
            'decision_on' => 'date',
            'action_deadline' => 'date',
            'recorded_at' => 'datetime',
            'responsible_named_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** The decision this case contests — R21.18's objection-to-appeal step. */
    public function contestedCase(): BelongsTo
    {
        return $this->belongsTo(self::class, 'contests_case_id');
    }

    /** The cases that contest this one's decision. */
    public function contestingCases(): HasMany
    {
        return $this->hasMany(self::class, 'contests_case_id');
    }

    /** Every day that was moved and everything that was corrected on it, each with why. */
    public function corrections(): HasMany
    {
        return $this->hasMany(LegalCaseChange::class, 'legal_case_id');
    }

    public function riskLinks(): HasMany
    {
        return $this->hasMany(LegalCaseRisk::class, 'legal_case_id');
    }

    /** Whether the matter is over, by any of the four ways it can be. */
    public function isClosed(): bool
    {
        return in_array((string) $this->stage, CaseVocabulary::CLOSED_STAGES, true);
    }

    /** Whether this type must name something it contests — an objection, an appeal. */
    public function mustContestSomething(): bool
    {
        return in_array((string) $this->type, CaseVocabulary::CONTESTS_SOMETHING, true);
    }

    /** Whether a model proposed this case rather than a person recording it. */
    public function isProposal(): bool
    {
        return (string) $this->provenance === 'ai_proposed';
    }

    /**
     * Whether the window to take the next step has passed with the case still open.
     *
     * Computed rather than stored, for the reason the risk register computes its overdue count: a
     * stored flag is right until midnight and wrong until something rewrites it. And the
     * consequence of missing this one is the matter itself — a deadline to object that passes is a
     * decision that stands.
     */
    public function isOverdue(?CarbonImmutable $asOf = null): bool
    {
        if ($this->action_deadline === null || $this->isClosed()) {
            return false;
        }

        return $this->action_deadline->toDateString()
            < ($asOf ?? (new EntityClock)->today($this->loadMissing('legalEntity')->legalEntity))->toDateString();
    }

    /**
     * The cases a figure or a report may be drawn from — R21.19.
     *
     * @param  Builder<LegalCase>  $query
     * @return Builder<LegalCase>
     */
    public function scopeAuthoritative(Builder $query): Builder
    {
        return $query->where('provenance', '<>', 'ai_proposed');
    }

    /**
     * @param  Builder<LegalCase>  $query
     * @return Builder<LegalCase>
     */
    public function scopeProposals(Builder $query): Builder
    {
        return $query->where('provenance', 'ai_proposed');
    }

    /**
     * The cases that are still running.
     *
     * @param  Builder<LegalCase>  $query
     * @return Builder<LegalCase>
     */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->whereNotIn('stage', CaseVocabulary::CLOSED_STAGES);
    }
}
