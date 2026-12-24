<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The research of a company stands still: since when, why, and who or what stopped it. */
final class ResearchPause extends Model
{
    use LegalEntityScoped;

    /** Pages are not read. Searches and what a model does go on. */
    public const READING = 'reading';

    /** Nothing goes out. What the company keeps itself is worked on as before. */
    public const RESEARCH = 'research';

    public const BY_A_PERSON = 'person';

    public const USED_UP = 'used_up';

    public const ASKS = 'asks';

    protected $guarded = ['id'];

    protected $attributes = ['cause' => self::BY_A_PERSON];

    protected function casts(): array
    {
        return ['paused_at' => 'immutable_datetime', 'resumed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function pausedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paused_by')->withTrashed();
    }

    /** @return BelongsTo<ResearchBudget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(ResearchBudget::class, 'research_budget_id');
    }

    /** @return BelongsTo<StrategyWatchlist, $this> */
    public function watchlist(): BelongsTo
    {
        return $this->belongsTo(StrategyWatchlist::class, 'watchlist_id');
    }
}
