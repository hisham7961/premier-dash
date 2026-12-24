<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A table of our own statistics that somebody brought, and where it came from. */
class StrategyChannelImport extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const FIGURES = 'figures';

    public const FEEDBACK = 'feedback';

    public const KINDS = [self::FIGURES, self::FEEDBACK];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['problems' => 'array', 'left_out' => 'array', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }

    /** @return BelongsTo<User, $this> */
    public function broughtBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brought_by')->withTrashed();
    }
}
