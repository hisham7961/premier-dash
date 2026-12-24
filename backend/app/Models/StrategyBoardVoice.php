<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one voice of the board said, worked out from the facts it was given. */
class StrategyBoardVoice extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_board_voices';

    public const FOR = 'for';

    public const ABSTAINS = 'abstains';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['against' => 'array', 'scores' => 'array', 'reasons' => 'array', 'challenges' => 'array', 'alternatives' => 'array', 'confidence' => 'array', 'rests_on' => 'array', 'given' => 'array'];
    }

    /** @return BelongsTo<StrategyBoardSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(StrategyBoardSession::class, 'session_id');
    }
}
