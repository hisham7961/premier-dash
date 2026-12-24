<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One point to settle about a possible partner. Some are settled by a paper only. */
class StrategyPartnerCheck extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const POINTS = ['registered', 'authority', 'exclusivity', 'vetted', 'agreement', 'capacity', 'references', 'terms', 'quality', 'no_conflict'];

    /** Nobody is any of these because somebody says so. */
    public const PROVEN = ['registered', 'authority', 'exclusivity', 'vetted', 'agreement'];

    public const ANSWERS = ['yes', 'no', 'unknown'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valid_until' => 'immutable_date'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StrategyEvidence::class, 'strategy_evidence_id');
    }
}
