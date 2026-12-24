<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One piece of evidence of one company. The database refuses a change of it. Written by `EvidenceDesk`. */
class StrategyEvidence extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source' => 'array', 'said' => 'array', 'confidence' => 'array', 'limitations' => 'array', 'observed_at' => 'immutable_datetime',
            'happened_from' => 'immutable_date', 'happened_to' => 'immutable_date', 'published_on' => 'immutable_date', 'fresh_until' => 'immutable_date',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(StrategyEvidenceLink::class);
    }

    /** What this one corrects. */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
