<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Why an opportunity was thought of, as it was seen on one day. The database refuses a change of one. */
class StrategyOpportunitySign extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    /** How much a sign says by itself. */
    public const STRONG = 'strong';

    public const FAIR = 'fair';

    public const FAINT = 'faint';

    /** Kept beside the figures, and given only to whoever may read customers. */
    public const LARGEST_CUSTOMER = 'largest_customer';

    /** Growth that would not be there without one customer. */
    public const THIN = 'thin';

    public const STRENGTHS = [self::STRONG, self::FAIR, self::FAINT, self::THIN];

    protected $attributes = ['figures' => '{}', 'limitations' => '[]', 'is_material' => true];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'titled' => 'array', 'told' => 'array', 'method' => 'array', 'figures' => 'array', 'limitations' => 'array', 'is_material' => 'boolean',
            'days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'seen_on' => 'immutable_date', 'data_as_of' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<StrategyOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(StrategyOpportunity::class, 'opportunity_id');
    }
}
