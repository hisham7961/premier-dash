<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A later day on which the same evidence was seen unchanged. The database refuses a change of it. Written by `EvidenceDesk`. */
class StrategyEvidenceSighting extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['observed_at' => 'immutable_datetime', 'fresh_until' => 'immutable_date'];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StrategyEvidence::class, 'strategy_evidence_id');
    }
}
