<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a piece of evidence is to a record of the same company. */
class StrategyEvidenceLink extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StrategyEvidence::class, 'strategy_evidence_id');
    }
}
