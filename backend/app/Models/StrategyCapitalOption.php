<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing a company would put capital into, go on with, change or stop, and what it would take.
 *
 * A request to be weighed beside others. Nothing here moves money or opens a budget.
 */
class StrategyCapitalOption extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const START = 'start';

    public const STOP = 'stop';

    public const ACTS = [self::START, 'grow', 'go_on', 'adjust', self::STOP];

    public const SUBJECTS = ['company', 'market', 'product', 'brand', 'place', 'equipment', 'people', 'other'];

    public const DRAFT = 'draft';

    public const ASKED = 'asked';

    public const WITHDRAWN = 'withdrawn';

    public const WENT_AHEAD = 'went_ahead';

    public const TURNED_DOWN = 'turned_down';

    public const STATES = [self::DRAFT, self::ASKED, self::WITHDRAWN, self::WENT_AHEAD, self::TURNED_DOWN];

    /** What is weighed: written down, and not over yet. */
    public const OPEN = [self::DRAFT, self::ASKED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['plan' => 'array', 'starts_on' => 'immutable_date', 'version' => 'integer', 'asked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
