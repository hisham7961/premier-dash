<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Why a price between two related parties is the price a stranger would have paid.
 *
 * An argument about figures the books already hold. Approving one accepts the argument and changes
 * no figure anywhere.
 */
class TransferPricingWorkpaper extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'approved_at' => 'datetime',
            'tested_transactions' => 'array',
            'rule_version_ids' => 'array',
            'range_low' => 'decimal:6',
            'range_high' => 'decimal:6',
            'tested_result' => 'decimal:6',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(RelatedParty::class, 'related_party_id');
    }

    public function arrangement(): BelongsTo
    {
        return $this->belongsTo(IntercompanyArrangement::class, 'intercompany_arrangement_id');
    }
}
