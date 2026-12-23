<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Money\Money;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded legal or compliance cost — V4 §4 (R4.18) and §24 (R24.25).
 *
 * ## Nothing here is a forecast
 *
 * `state` is `incurred` or `committed`: money spent or money owed. A projection is derived from
 * these rows at read time, published under its own key with its own state and its own named basis,
 * and never written back. R4.18's requirement is that *"the forecast and the commitment are never a
 * single number"*, and the shortest road to that single number is a table that can hold both — so
 * this one cannot.
 *
 * ## A paid penalty is a cost; a potential penalty is not
 *
 * {@see LegalCostVocabulary::PENALTY_PAID} is an amount an authority imposed and the business
 * settled. A modelled exposure is the risk register's figure, labelled `estimated` or `range` and
 * never summed with anything recorded. §35 draws that line, and two tables keep it drawn.
 */
class LegalCost extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            // Exact decimals, never floats — the repository's float ban, and the same scale every
            // other money column in this module carries.
            'amount' => 'decimal:6',
            'period_start' => 'date',
            'period_end' => 'date',
            'incurred_on' => 'date',
            'due_on' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'legal_case_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(LegalEntityRegistration::class, 'legal_entity_registration_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return BelongsTo<LegalRiskFine, $this> the decision about a fine it pays, where it pays one */
    public function fine(): BelongsTo
    {
        return $this->belongsTo(LegalRiskFine::class, 'legal_risk_fine_id');
    }

    public function money(): Money
    {
        return Money::of((string) $this->amount, (string) $this->currency);
    }

    /** Whether this money is already gone, as opposed to owed. */
    public function isSpent(): bool
    {
        return LegalCostVocabulary::isSpent((string) $this->state);
    }

    /**
     * Costs already spent.
     *
     * Two scopes rather than one with an argument, because the pair is the requirement: every
     * caller that reads one has to be able to show the reader which of the two it read, and a
     * single `ofState($state)` helper makes the two figures look interchangeable at the call site.
     *
     * @param  Builder<LegalCost>  $query
     * @return Builder<LegalCost>
     */
    public function scopeIncurred(Builder $query): Builder
    {
        return $query->where('state', LegalCostVocabulary::INCURRED);
    }

    /**
     * Costs contracted or scheduled and not yet spent.
     *
     * @param  Builder<LegalCost>  $query
     * @return Builder<LegalCost>
     */
    public function scopeCommitted(Builder $query): Builder
    {
        return $query->where('state', LegalCostVocabulary::COMMITTED);
    }
}
