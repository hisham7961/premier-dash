<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeepsFormerAnswers;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What stands out on a page: a fact, a possible issue or a question, for as long as it is seen. */
class StrategyPresenceFinding extends Model
{
    use KeepsFormerAnswers;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const FACT = 'fact';

    public const POSSIBLE_ISSUE = 'possible_issue';

    public const QUESTION = 'question';

    public const OPEN = 'open';

    /** It was looked for again and is not there any more. */
    public const CLEARED = 'cleared';

    /** Somebody looked at it and said that nothing has to be done. */
    public const SET_ASIDE = 'set_aside';

    public const STATES = [self::OPEN, self::CLEARED, self::SET_ASIDE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said' => 'array', 'confidence' => 'array', 'asks_the_law' => 'boolean', 'first_seen_on' => 'immutable_date', 'last_seen_on' => 'immutable_date', 'cleared_on' => 'immutable_date', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
