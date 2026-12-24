<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a model wrote about a finished session, with every number in it found in the packet. */
class StrategyBoardWords extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_board_words';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['written_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyBoardSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(StrategyBoardSession::class, 'session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
