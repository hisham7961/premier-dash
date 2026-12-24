<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The options of a decision side by side, and what follows from them or why nothing does. */
class StrategyBoardResult extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_board_results';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['matrix' => 'array', 'weights' => 'array', 'sensitivity' => 'array', 'checks' => 'array', 'why' => 'array', 'gaps' => 'array', 'confidence' => 'array', 'rests_on' => 'array', 'weights_version' => 'integer'];
    }

    /** @return BelongsTo<StrategyBoardSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(StrategyBoardSession::class, 'session_id');
    }
}
