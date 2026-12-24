<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A number that was shown in public on a day, or that stood in an export of our own. */
class StrategyChannelFigure extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const SHOWN = 'public';

    public const EXPORT = 'export';

    /** What a network shows to everybody. */
    public const IN_PUBLIC = ['views', 'likes', 'comments', 'shares', 'followers', 'posts'];

    /** What only the owner of an account is shown. Without an export nobody here knows them. */
    public const OWN_ONLY = ['reach', 'impressions', 'saves', 'clicks', 'spend', 'conversions'];

    public const METRICS = [...self::IN_PUBLIC, ...self::OWN_ONLY];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'seen_on' => 'immutable_date'];
    }

    /** @return BelongsTo<StrategyPresencePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StrategyPresencePlace::class, 'strategy_presence_place_id');
    }

    /** @return BelongsTo<StrategySocialPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(StrategySocialPost::class, 'strategy_social_post_id');
    }

    /** @return BelongsTo<StrategyChannelImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(StrategyChannelImport::class, 'strategy_channel_import_id');
    }
}
