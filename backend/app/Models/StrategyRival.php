<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a competitor is to one company, beside its row in the book of outside parties. */
class StrategyRival extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DIRECT = 'direct';

    public const INDIRECT = 'indirect';

    public const ASPIRATIONAL = 'aspirational';

    public const KINDS = [self::DIRECT, self::INDIRECT, self::ASPIRATIONAL];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said_at' => 'immutable_datetime', 'out_of_date_since' => 'immutable_datetime', 'worked_because' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function score(): BelongsTo
    {
        return $this->belongsTo(StrategyScore::class, 'fit_score_id');
    }

    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
