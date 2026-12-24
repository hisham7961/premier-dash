<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A plan and its figures as they were worked out one day. It is never changed. */
class StrategyMarketEntryVersion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'offer_keys' => 'array', 'plan' => 'array', 'what_for' => 'array', 'figures' => 'array', 'asks' => 'array', 'stops' => 'array'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(StrategyMarketEntry::class, 'strategy_market_entry_id');
    }

    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
