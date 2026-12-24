<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a series of a competitor shows or lets expect, and which of the four it is. */
class StrategyRivalOutlook extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const ANOMALY = 'anomaly';

    public const OBSERVED = 'observed_change';

    public const HYPOTHESIS = 'hypothesis';

    public const FORECAST = 'forecast';

    public const TO_WATCH = 'to_watch';

    public const KINDS = [self::ANOMALY, self::OBSERVED, self::HYPOTHESIS, self::FORECAST, self::TO_WATCH];

    public const CURRENT = 'current';

    public const REPLACED = 'replaced';

    public const SETTLED = 'settled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said' => 'array', 'basis' => 'array', 'forecast' => 'array', 'limits' => 'array', 'instead' => 'array', 'confidence' => 'array', 'expected_from' => 'immutable_date', 'expected_to' => 'immutable_date', 'worked_on' => 'immutable_date', 'out_of_date_since' => 'immutable_datetime', 'came_to' => 'array', 'settled_on' => 'immutable_date'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalItem::class, 'strategy_rival_item_id');
    }
}
