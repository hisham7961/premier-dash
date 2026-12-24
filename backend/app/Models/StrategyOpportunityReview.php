<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody concluded on one day from how an opportunity went. The database refuses a change of one. */
class StrategyOpportunityReview extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const PROGRESS = 'progress';

    public const OUTCOME = 'outcome';

    public const OUTCOMES = ['reached', 'partly', 'missed', 'not_known'];

    protected $attributes = ['reasons' => '[]', 'about' => '[]'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stood' => 'array', 'reasons' => 'array', 'about' => 'array', 'on_day' => 'immutable_date', 'next_review_on' => 'immutable_date'];
    }

    /** @return BelongsTo<StrategyOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(StrategyOpportunity::class, 'opportunity_id');
    }

    /** @return BelongsTo<User, $this> */
    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }
}
