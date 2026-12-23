<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedForTheGroup;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Who belongs to a group from a day on, how much of each is the group's, and how each is taken in. */
class ConsolidationStructure extends Model implements ReadByHolders
{
    use DecidedForTheGroup;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'decided_at' => 'datetime'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(ConsolidationMember::class)->orderBy('id');
    }

    /** What was decided about companies that look like one business kept twice. */
    public function rulings(): HasMany
    {
        return $this->hasMany(ConsolidationPairRuling::class)->orderBy('id');
    }
}
