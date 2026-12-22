<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What two related parties agreed: a loan, a shared cost, a management fee, a royalty, a dividend.
 *
 * The terms as recorded. Figures worked out from them are estimates and are stored nowhere.
 */
class IntercompanyArrangement extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'declared_on' => 'date',
            'payable_on' => 'date',
            'principal' => 'decimal:6',
            'gross_amount' => 'decimal:6',
            'annual_rate_percent' => 'decimal:4',
            'price_rate_percent' => 'decimal:4',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(RelatedParty::class, 'related_party_id');
    }

    public function shareholding(): BelongsTo
    {
        return $this->belongsTo(LegalEntityFact::class, 'shareholding_fact_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(IntercompanyArrangementEntry::class, 'intercompany_arrangement_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(IntercompanyArrangementEvidence::class, 'intercompany_arrangement_id');
    }

    public function workpapers(): HasMany
    {
        return $this->hasMany(TransferPricingWorkpaper::class, 'intercompany_arrangement_id');
    }
}
