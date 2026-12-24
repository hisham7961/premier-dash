<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The words that left for a search, where each of them came from, and what came back. Only this company reads them. */
class StrategySearch extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const WAITING = 'waiting';

    /** A word in it may not leave the company any more, so it was not asked. */
    public const WITHHELD = 'withheld';

    public const NOT_ASKED = 'not_asked';

    public const STATES = [self::WAITING, 'answered', 'no_provider', 'failed', 'paused', 'over_budget', self::WITHHELD, self::NOT_ASKED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['origin' => 'array', 'asked' => 'array', 'hits' => 'array', 'asked_at' => 'immutable_datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(StrategyResearchRun::class, 'strategy_research_run_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyWatchItem::class, 'strategy_watch_item_id');
    }
}
