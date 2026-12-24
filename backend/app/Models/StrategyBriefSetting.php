<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * When one person wants which brief of one company, and how.
 *
 * @property array<string, array<string, mixed>> $rhythms
 * @property array<string, string> $told the last slot of each kind they were told of, or that was passed over
 * @property list<string> $puts_first
 */
class StrategyBriefSetting extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rhythms' => 'array', 'told' => 'array', 'puts_first' => 'array', 'answer_within_hours' => 'integer', 'paused_until' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function standIn(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stand_in_id');
    }
}
