<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a company wants to know of somebody it could buy from or sell through, before anybody speaks to them. */
class StrategyPartner extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['handles' => 'array', 'channels' => 'array', 'risks' => 'array', 'contact_seen_on' => 'immutable_date'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }

    public function score(): BelongsTo
    {
        return $this->belongsTo(StrategyScore::class, 'score_id');
    }
}
