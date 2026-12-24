<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A feasibility paper on an opportunity. What it says stands in its versions. */
class StrategyPaper extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }

    /** @return BelongsTo<StrategyOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(StrategyOpportunity::class, 'opportunity_id');
    }

    /** @return HasMany<StrategyPaperVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(StrategyPaperVersion::class);
    }
}
