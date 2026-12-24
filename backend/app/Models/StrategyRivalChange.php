<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was seen to be different at a competitor from one look to the next. */
class StrategyRivalChange extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const OBSERVED = 'observed_change';

    public const ANOMALY = 'anomaly';

    public const MATERIAL = 'material';

    public const NOTABLE = 'notable';

    public const MINOR = 'minor';

    public const WEIGHTS = [self::MATERIAL, self::NOTABLE, self::MINOR];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['was' => 'array', 'is' => 'array', 'because' => 'array', 'said' => 'array', 'was_seen_on' => 'immutable_date', 'seen_on' => 'immutable_date', 'told_at' => 'immutable_datetime', 'is_news' => 'boolean'];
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
