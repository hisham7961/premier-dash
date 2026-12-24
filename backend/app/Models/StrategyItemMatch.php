<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One of our offers beside one of theirs: the same, a substitute, or neither. */
class StrategyItemMatch extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const EXACT = 'exact';

    public const SUBSTITUTE = 'substitute';

    public const REFUSED = 'refused';

    public const SUGGESTED = 'suggested';

    public const CONFIRMED = 'confirmed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['basis' => 'array', 'against' => 'array', 'confidence' => 'array', 'decided_at' => 'immutable_datetime', 'is_disputed' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalItem::class, 'strategy_rival_item_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
