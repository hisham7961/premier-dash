<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One decision of an authority about a fine: all of what it asks for from that day on, and by which paper.
 *
 * Written by `RiskFines` and never rewritten. A later decision takes over from it and leaves it readable.
 *
 * @property int $id
 * @property int $legal_risk_id
 * @property int $legal_entity_id
 * @property int|null $legal_case_id
 * @property string $amount
 * @property string $currency
 * @property array<string, mixed> $was
 * @property string $state
 * @property bool $lowers
 * @property bool $on_tax_register
 */
class LegalRiskFine extends Model
{
    use LegalEntityScoped;

    /** It asks for less than what stands, and nobody else has agreed yet. */
    public const WAITING = 'waiting';

    public const STANDS = 'stands';

    /** A later decision took over from it. */
    public const REPLACED = 'replaced';

    public const REFUSED = 'refused';

    public const TAKEN_BACK = 'taken_back';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:6',
            'decided_on' => 'date',
            'due_on' => 'date',
            'was' => 'array',
            'lowers' => 'boolean',
            'on_tax_register' => 'boolean',
            'recorded_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<LegalRisk, $this> */
    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    /** @return BelongsTo<LegalCase, $this> */
    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'legal_case_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }

    /** @return BelongsTo<LegalCorrespondence, $this> */
    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'correspondence_id');
    }

    /** @return BelongsTo<self, $this> the decision this one takes over from */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    /** @return BelongsTo<LegalTaxLiabilityEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(LegalTaxLiabilityEvent::class, 'legal_tax_liability_event_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** @return HasMany<LegalCost, $this> what was paid of it, and what is agreed to be paid on a later day */
    public function payments(): HasMany
    {
        return $this->hasMany(LegalCost::class, 'legal_risk_fine_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->where('state', self::STANDS);
    }

    public function money(): Money
    {
        return Money::of((string) $this->amount, (string) $this->currency);
    }
}
