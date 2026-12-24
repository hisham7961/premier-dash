<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One point of an analysis with its day and what it rests on. It is replaced and never changed. */
class StrategyAnalysisItem extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const SUGGESTED = 'suggested';

    public const KEPT = 'kept';

    public const LEFT_OUT = 'left_out';

    public const REPLACED = 'replaced';

    public const BY_PERSON = 'person';

    public const BY_ENGINE = 'engine';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said' => 'array', 'says' => 'array', 'on_day' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** Whom a point is about by now, where it is about a party: a point is never written again, and a party may have been joined with another since. */
    public function partyId(): ?int
    {
        return isset($this->says['party_id']) ? StrategyParty::whichCountsFor((int) $this->says['party_id']) : null;
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(StrategyAnalysis::class, 'strategy_analysis_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
