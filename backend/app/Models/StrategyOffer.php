<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedByAPerson;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a company offers. A product of the books is linked by its account and its number there and is
 * not copied: what it earned is asked of the books, and what is asked for it in public is a fact of its own.
 */
class StrategyOffer extends Model
{
    use DecidedByAPerson;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const KINDS = ['product', 'service', 'plan', 'family', 'package', 'app'];

    public const PERIODS = ['day', 'week', 'month', 'year'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['features' => 'array', 'limits' => 'array', 'links' => 'array', 'period_every' => 'integer'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(StrategyBrand::class, 'strategy_brand_id');
    }
}
