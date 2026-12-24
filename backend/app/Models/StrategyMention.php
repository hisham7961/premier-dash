<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeepsFormerAnswers;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A public page of somebody else that names us. What may be wrong with it is a question for a person and accuses nobody. */
class StrategyMention extends Model
{
    use KeepsFormerAnswers;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const FACT = 'fact';

    public const POSSIBLE_ISSUE = 'possible_issue';

    public const QUESTION = 'question';

    public const OPEN = 'open';

    public const LOOKED_AT = 'looked_at';

    public const SET_ASIDE = 'set_aside';

    public const STATES = [self::OPEN, self::LOOKED_AT, self::SET_ASIDE];

    public const KINDS = ['article', 'review', 'video', 'shop', 'directory', 'other'];

    public const ISSUES = ['looks_like_our_site', 'uses_our_name', 'price_far_below', 'unknown_seller', 'concern'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['signs' => 'array', 'named' => 'array', 'concerns' => 'array', 'published_on' => 'immutable_date', 'first_seen_on' => 'immutable_date', 'last_seen_on' => 'immutable_date', 'looked_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyParty, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by')->withTrashed();
    }
}
