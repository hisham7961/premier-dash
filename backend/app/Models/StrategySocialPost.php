<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something published on a channel. Of what it says only the title is kept. */
class StrategySocialPost extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['topics' => 'array', 'offer_keys' => 'array', 'published_on' => 'immutable_date', 'first_seen_on' => 'immutable_date', 'last_seen_on' => 'immutable_date'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }
}
