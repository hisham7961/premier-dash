<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What came in of one thing that was agreed to be measured, by its day. */
class StrategyOpportunityReading extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    /** Between the least and the most that were agreed. */
    public const WITHIN = 'within';

    public const BETTER = 'better';

    public const WORSE = 'worse';

    /** Not nought and not as expected: nobody knows. It is read again. */
    public const NOT_KNOWN = 'not_known';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actual' => 'array', 'agreed' => 'array', 'variance' => 'array', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'read_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(StrategyOpportunity::class, 'opportunity_id');
    }

    /** @return BelongsTo<StrategyPaperVersion, $this> */
    public function paperVersion(): BelongsTo
    {
        return $this->belongsTo(StrategyPaperVersion::class, 'paper_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }
}
