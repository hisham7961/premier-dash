<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one owner was paid of a dividend, written down by a person after it was paid.
 *
 * @property int $id
 * @property int $legal_entity_id
 * @property int $legal_governance_act_id
 * @property int $legal_entity_fact_id
 * @property string $amount
 * @property string|null $tax_withheld what was held back for the authority, null where nobody said
 * @property string $currency
 * @property string $reference
 */
class LegalDividendPayment extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_dividend_payments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'paid_on' => 'date', 'amount' => 'decimal:6', 'tax_withheld' => 'decimal:6',
            'recorded_at' => 'datetime', 'withdrawn_at' => 'datetime',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('withdrawn_at');
    }

    /** @return BelongsTo<LegalGovernanceAct, $this> */
    public function act(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'legal_governance_act_id');
    }

    /** @return BelongsTo<LegalEntityFact, $this> */
    public function holding(): BelongsTo
    {
        return $this->belongsTo(LegalEntityFact::class, 'legal_entity_fact_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
