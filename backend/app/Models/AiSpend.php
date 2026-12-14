<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI call's money, through its three states.
 *
 * `reserved` is written before the request goes out and is what makes the budget a gate rather
 * than a report. `settled` carries what it actually cost. `released` is a call that never
 * happened — a refusal, a timeout before the gateway took it — and its hold goes back.
 *
 * A settled row with `cost_known` false is the honest record of a call the gateway never
 * priced: the estimate stands as the charge, and the figure is marked as not measured so a
 * report of spending can say how much of itself it is sure about.
 */
class AiSpend extends Model
{
    use HasFactory;

    public const RESERVED = 'reserved';

    public const SETTLED = 'settled';

    public const RELEASED = 'released';

    /** The table is `ai_spend`: spend is already a mass noun, and `ai_spends` reads as a verb. */
    protected $table = 'ai_spend';

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::RESERVED, 'cost_known' => false];

    protected function casts(): array
    {
        return [
            'cost_known' => 'boolean',
            'reserved_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AiModel, $this> */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What this row counts against a budget: the real cost if there is one, else the estimate. */
    public function charge(): string
    {
        return (string) ($this->cost_known ? ($this->actual_cost ?? $this->estimated_cost) : $this->estimated_cost);
    }
}
