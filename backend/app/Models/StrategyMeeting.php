<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's meeting over one brief. What is said in it stands in a conversation of the assistant, which
 * judges each turn again when it is read. Here is only which conversation that is.
 *
 * @property list<int> $reports numbers of files of this person
 */
class StrategyMeeting extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reports' => 'array', 'ai_conversation_id' => 'integer', 'conversation_gone_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyBrief, $this> */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(StrategyBrief::class, 'brief_id');
    }
}
