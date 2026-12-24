<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A site or a channel that is looked at: ours, or of a competitor somebody confirmed. */
class StrategyPresencePlace extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const SITE = 'site';

    /** What a site or a network publishes for programs, read without an account. */
    public const FEED = 'feed';

    public const NETWORKS = ['instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin'];

    public const CHANNELS = [self::FEED, ...self::NETWORKS];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_followed' => 'boolean', 'walked' => 'array', 'tried_at' => 'immutable_datetime', 'turn_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime', 'walked_at' => 'immutable_datetime', 'certificate_until' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyParty, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function isOurs(): bool
    {
        return $this->strategy_party_id === null;
    }

    public function isASite(): bool
    {
        return $this->kind === self::SITE;
    }
}
