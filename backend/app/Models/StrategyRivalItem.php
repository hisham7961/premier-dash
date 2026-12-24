<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One product, service, plan or app of a competitor, as it was seen. */
class StrategyRivalItem extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const PRODUCT = 'product';

    public const SERVICE = 'service';

    public const PLAN = 'plan';

    public const APP = 'app';

    public const KINDS = [self::PRODUCT, self::SERVICE, self::PLAN, self::APP];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['identifiers' => 'array', 'features' => 'array', 'limits' => 'array', 'first_seen_on' => 'immutable_date', 'last_seen_on' => 'immutable_date', 'gone_since' => 'immutable_date'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalPage::class, 'strategy_rival_page_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(StrategyRivalPrice::class, 'strategy_rival_item_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(StrategyItemMatch::class, 'strategy_rival_item_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }
}
