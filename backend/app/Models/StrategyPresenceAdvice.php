<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeepsFormerAnswers;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something people could do, and a draft for it. Nothing of it is carried out by the platform. */
class StrategyPresenceAdvice extends Model
{
    use KeepsFormerAnswers;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const PROPOSED = 'proposed';

    public const TAKEN = 'taken';

    public const DONE = 'done';

    public const DROPPED = 'dropped';

    /** What it was about is not so any more. */
    public const PAST = 'past';

    public const STATES = [self::PROPOSED, self::TAKEN, self::DONE, self::DROPPED, self::PAST];

    public const AREAS = ['site', 'content', 'reputation'];

    public const EFFORTS = ['small', 'medium', 'large'];

    protected $table = 'strategy_presence_advice';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said' => 'array', 'why' => 'array', 'supposed' => 'array', 'measure' => 'array', 'steps' => 'array', 'confidence' => 'array', 'finding_ids' => 'array', 'offer_keys' => 'array', 'asks_the_law' => 'boolean', 'worked_on' => 'immutable_date', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }

    /** @return BelongsTo<StrategyMention, $this> */
    public function mention(): BelongsTo
    {
        return $this->belongsTo(StrategyMention::class, 'strategy_mention_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function draftedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'drafted_by')->withTrashed();
    }
}
