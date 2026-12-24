<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What people wrote, in sum and by language. Neither who wrote nor what. */
class StrategyFeedbackSum extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tone' => 'array', 'themes' => 'array', 'confidence' => 'array', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }

    /** @return BelongsTo<StrategyChannelImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(StrategyChannelImport::class, 'strategy_channel_import_id');
    }
}
