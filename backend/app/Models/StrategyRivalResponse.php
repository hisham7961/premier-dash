<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was chosen as an answer to something a competitor did, and how it went after people did it. */
class StrategyRivalResponse extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const CHOSEN = 'chosen';

    public const CARRIED_OUT = 'carried_out';

    public const LOOKED_AT = 'looked_at';

    public const DROPPED = 'dropped';

    public const STATES = [self::CHOSEN, self::CARRIED_OUT, self::LOOKED_AT, self::DROPPED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effect' => 'array', 'review_on' => 'immutable_date', 'carried_out_on' => 'immutable_date', 'looked_at_on' => 'immutable_date', 'outcome' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalChange::class, 'strategy_rival_change_id');
    }

    public function outlook(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalOutlook::class, 'strategy_rival_outlook_id');
    }

    public function chosenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chosen_by')->withTrashed();
    }

    public function carriedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'carried_out_by')->withTrashed();
    }

    public function lookedAtBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'looked_at_by')->withTrashed();
    }
}
