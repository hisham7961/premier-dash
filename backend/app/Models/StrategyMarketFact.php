<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One thing somebody saw or said of a market. It is never changed; a later one takes its place. */
class StrategyMarketFact extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['names' => 'array', 'about_from' => 'immutable_date', 'about_to' => 'immutable_date', 'published_on' => 'immutable_date', 'seen_on' => 'immutable_date'];
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(StrategyMarket::class, 'strategy_market_id');
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StrategyEvidence::class, 'strategy_evidence_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }

    /** The one that says it differently now. */
    public function replacedBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }
}
