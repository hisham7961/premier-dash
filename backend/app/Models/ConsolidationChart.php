<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedForTheGroup;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The group's own accounts from a day on, and where each account of each company goes. */
class ConsolidationChart extends Model implements ReadByHolders
{
    use DecidedForTheGroup;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'decided_at' => 'datetime'];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(ConsolidationAccount::class)->orderBy('position')->orderBy('code');
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ConsolidationMapping::class)->orderBy('id');
    }
}
