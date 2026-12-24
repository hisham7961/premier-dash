<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeepsFormerAnswers;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A country, a part of one, a segment, a niche or an online market, as one company looks at it. */
class StrategyMarket extends Model
{
    use KeepsFormerAnswers;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const COUNTRY = 'country';

    public const AREA = 'area';

    public const SEGMENT = 'segment';

    public const NICHE = 'niche';

    public const ONLINE = 'online';

    public const KINDS = [self::COUNTRY, self::AREA, self::SEGMENT, self::NICHE, self::ONLINE];

    public const SUGGESTED = 'suggested';

    public const FOLLOWED = 'followed';

    public const SET_ASIDE = 'set_aside';

    /** Suggested by the server, and what it was found in no longer shows it. Nobody decided that. */
    public const GONE = 'gone';

    public const STATES = [self::SUGGESTED, self::FOLLOWED, self::SET_ASIDE, self::GONE];

    public const BUYERS = ['consumers', 'businesses', 'both'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['countries' => 'array', 'models' => 'array', 'offer_keys' => 'array', 'because' => 'array', 'decided_at' => 'immutable_datetime', 'looked_at' => 'immutable_datetime'];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function facts(): HasMany
    {
        return $this->hasMany(StrategyMarketFact::class);
    }
}
