<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A price of a competitor as it stood on one day. The database refuses a change. */
class StrategyRivalPrice extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const LIST = 'list';

    public const OFFER = 'offer';

    public const FROM = 'from';

    public const TO = 'to';

    public const KINDS = [self::LIST, self::OFFER, self::FROM, self::TO];

    public const TAXES = ['included', 'excluded', 'unknown'];

    public const SHIPPINGS = ['included', 'extra', 'unknown'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen_on' => 'immutable_date', 'valid_from' => 'immutable_date', 'valid_until' => 'immutable_date', 'doubts' => 'array'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalItem::class, 'strategy_rival_item_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }
}
