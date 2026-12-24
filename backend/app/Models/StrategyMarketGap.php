<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeepsFormerAnswers;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something that is asked for and not well served, with what speaks for it and against it. */
class StrategyMarketGap extends Model
{
    use KeepsFormerAnswers;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const SUGGESTED = 'suggested';

    public const CONFIRMED = 'confirmed';

    public const SET_ASIDE = 'set_aside';

    /** Suggested by the server, and what it was found in no longer shows it. Nobody decided that. */
    public const GONE = 'gone';

    public const STATES = [self::SUGGESTED, self::CONFIRMED, self::SET_ASIDE, self::GONE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['asked' => 'array', 'offered' => 'array', 'could' => 'array', 'against' => 'array', 'confidence' => 'array', 'first_seen_on' => 'immutable_date', 'last_seen_on' => 'immutable_date', 'decided_at' => 'immutable_datetime'];
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(StrategyMarket::class, 'strategy_market_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
