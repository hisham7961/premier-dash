<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change that was seen on something that is followed. Nobody changes it afterwards. */
class StrategyWatchChange extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const MINOR = 'minor';

    public const NOTABLE = 'notable';

    public const MAJOR = 'major';

    /** From the lightest to the heaviest. */
    public const WEIGHTS = [self::MINOR, self::NOTABLE, self::MAJOR];

    public const KINDS = ['price', 'offer', 'availability', 'new_item', 'item_not_shown', 'published', 'reviews', 'about_them', 'wording', 'gone', 'new_find', 'law'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['names' => 'array', 'doubts' => 'array', 'happened_on' => 'immutable_date', 'published_on' => 'immutable_date', 'seen_before_at' => 'immutable_datetime', 'observed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyWatchItem::class, 'strategy_watch_item_id');
    }
}
