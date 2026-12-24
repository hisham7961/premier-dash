<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One search to ask or one site to read, done once in its run. */
class StrategyResearchStep extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const SEARCH = 'search';

    public const READ = 'read';

    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    public const DONE = 'done';

    /** It was tried and there is no answer, or it was left out. Why stands beside it. */
    public const NOT_DONE = 'not_done';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['versions' => 'array', 'told' => 'array', 'taken_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(StrategyResearchRun::class, 'strategy_research_run_id');
    }

    public function search(): BelongsTo
    {
        return $this->belongsTo(StrategySearch::class, 'strategy_search_id');
    }
}
