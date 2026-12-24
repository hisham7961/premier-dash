<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedByAPerson;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An address of a company, or a name or word it is known by. That it is theirs is the word of whoever
 * confirmed it, until `supported_by` says what else shows it. It holds no key and no password of any site.
 */
class StrategyAsset extends Model
{
    use DecidedByAPerson;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const NETWORKS = ['instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin'];

    /** The ones that are a site of the company itself, on which its other addresses are looked for. */
    public const SITES = ['website', 'store'];

    /** The ones without an address. */
    public const WORDS = ['alias', 'keyword'];

    public const KINDS = [...self::SITES, 'product_page', ...self::NETWORKS, 'marketplace', 'app_store', 'google_play', 'other', ...self::WORDS];

    public const OFFICIAL = 'official';

    /** Somebody else sells there what the company makes or brings in. It is nobody's own address but theirs. */
    public const RESELLER = 'reseller';

    public const AUDIENCES = ['consumer', 'business'];

    public const HOW_OFTEN = ['never', 'day', 'week', 'month'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['supported_by' => 'array', 'looked_at' => 'immutable_datetime'];
    }

    public function isAWord(): bool
    {
        return in_array($this->kind, self::WORDS, true);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(StrategyBrand::class, 'strategy_brand_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(StrategyOffer::class, 'strategy_offer_id');
    }

    public function foundFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'found_from_id');
    }
}
