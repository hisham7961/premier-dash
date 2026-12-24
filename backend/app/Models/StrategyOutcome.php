<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What came of an approved decision, by the figure that was agreed on before. */
class StrategyOutcome extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_outcomes';

    protected $attributes = ['beside' => '[]', 'could_not_say' => '[]'];

    public const AS_EXPECTED = 'as_expected';

    public const BETTER = 'better';

    public const WORSE = 'worse';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['measure' => 'array', 'before' => 'array', 'after' => 'array', 'beside' => 'array', 'could_not_say' => 'array', 'expected' => 'decimal:6', 'variance' => 'decimal:6', 'off_percent' => 'decimal:2', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date'];
    }

    /** @return BelongsTo<StrategyDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(StrategyDecision::class, 'decision_id');
    }

    /** @return BelongsTo<StrategyDecisionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(StrategyDecisionVersion::class, 'decision_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function toldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'told_by')->withTrashed();
    }
}
