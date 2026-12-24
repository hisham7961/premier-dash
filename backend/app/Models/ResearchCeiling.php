<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What several companies may take together, beside what each may by itself. Read through `Research\Limits\Ceilings`. */
final class ResearchCeiling extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['reaches_all' => false, 'is_on' => true];

    protected function casts(): array
    {
        return ['reaches_all' => 'boolean', 'is_on' => 'boolean', 'month_pages' => 'integer'];
    }

    /** @return HasMany<ResearchCeilingCompany, $this> */
    public function companies(): HasMany
    {
        return $this->hasMany(ResearchCeilingCompany::class);
    }

    /** @return BelongsTo<User, $this> */
    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by')->withTrashed();
    }
}
