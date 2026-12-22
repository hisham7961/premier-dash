<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tax provision: what this business expects to owe, before anyone has agreed — V4 R10.18.
 *
 * The lifecycle is `CashFlowAssumption`'s and the isolation is `LegalRisk`'s. An approved
 * provision is never edited; a revised estimate is a new row, and `superseded_by_id` keeps the
 * chain so a figure a past set of accounts cited can still be read.
 *
 * `current()` is the scope every reader wants and the one easy to forget: a provision that has
 * been superseded is history, and summing it with its replacement would double the estimate.
 */
class LegalTaxProvision extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [self::PROPOSED, self::APPROVED, self::REJECTED, self::WITHDRAWN];

    /** The decisions that close a proposal. A withdrawal is the proposer's own. */
    public const DECISIONS = [self::APPROVED, self::REJECTED, self::WITHDRAWN];

    protected $fillable = [
        'legal_entity_id',
        'jurisdiction_id',
        'tax_type',
        'period_from',
        'period_to',
        'amount',
        'currency_code',
        'basis',
        'basis_ar',
        'status',
        'content_digest',
        'proposed_by',
        'proposed_at',
        'decided_by',
        'decided_at',
        'decision_note',
        'superseded_by_id',
    ];

    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'proposed_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /** The figure the accounts carry now: approved, and not replaced by a later estimate. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED)->whereNull('superseded_by_id');
    }

    public function scopeAwaitingDecision(Builder $query): Builder
    {
        return $query->where('status', self::PROPOSED);
    }

    /**
     * The digest an approval is spent on.
     *
     * Over the five things that make the provision the claim it is. An approval granted for one
     * amount cannot be carried to another, and a period or a currency changing is as much a new
     * claim as the number changing. The basis is in it because an estimate whose stated reason has
     * changed is a different estimate, however the number reads.
     */
    public static function digestFor(
        string $taxType,
        string $periodFrom,
        string $periodTo,
        string $amount,
        string $currency,
        string $basis,
    ): string {
        return hash('sha256', implode('|', [$taxType, $periodFrom, $periodTo, $amount, strtoupper($currency), $basis]));
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function isOpen(): bool
    {
        return $this->status === self::PROPOSED;
    }
}
