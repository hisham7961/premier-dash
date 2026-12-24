<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeepsFormerAnswers;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What it would take to go into a market. What it says stands in its versions. */
class StrategyMarketEntry extends Model
{
    use KeepsFormerAnswers;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DRAFT = 'draft';

    public const READY = 'ready';

    public const SET_ASIDE = 'set_aside';

    public const STATES = [self::DRAFT, self::READY, self::SET_ASIDE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(StrategyMarket::class, 'strategy_market_id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(StrategyMarketEntryVersion::class);
    }

    public function newest(): HasOne
    {
        return $this->hasOne(StrategyMarketEntryVersion::class)->ofMany('version', 'max');
    }
}
