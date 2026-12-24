<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something of a competitor that was seen or said in public, from the first day to the last it stood there. */
class StrategyRivalSighting extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['happened_on' => 'immutable_date', 'published_on' => 'immutable_date', 'valid_until' => 'immutable_date', 'seen_on' => 'immutable_date', 'last_seen_on' => 'immutable_date', 'gone_since' => 'immutable_date', 'doubts' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalItem::class, 'strategy_rival_item_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }
}
