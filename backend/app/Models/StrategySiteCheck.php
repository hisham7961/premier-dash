<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One look at one page of a site, as it was then. */
class StrategySiteCheck extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['found' => 'array', 'checked_on' => 'immutable_date', 'checked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }
}
