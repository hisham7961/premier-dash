<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One version of a feasibility paper, worked out once. The database refuses a change of one. */
class StrategyPaperVersion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $attributes = ['figures' => '{}', 'gaps' => '[]'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content' => 'array', 'figures' => 'array', 'gaps' => 'array', 'verdict' => 'array', 'law' => 'array'];
    }

    /** @return BelongsTo<StrategyPaper, $this> */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(StrategyPaper::class, 'strategy_paper_id');
    }

    /** @return BelongsTo<User, $this> */
    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
