<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ai\Privacy\Classification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An ordered preference of models for one kind of work.
 *
 * The profile carries its own classification ceiling, independent of its models'. Widening a
 * provider must not silently widen every profile that happens to include it, so a profile for
 * public summaries stays capped where the owner capped it.
 */
class AiRoutingProfile extends Model
{
    use HasFactory;

    public const PURPOSES = ['chat', 'report', 'insight', 'classify', 'summarise'];

    protected $guarded = ['id'];

    /** The table's own defaults, so a just-created row does not answer null to any of them. */
    protected $attributes = [
        'max_classification' => Classification::INTERNAL,
        'is_enabled' => false,
    ];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    /** @return HasMany<AiRoutingStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(AiRoutingStep::class)->orderBy('position');
    }
}
