<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ReadByHolders;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One company on the list of a group, shown to whoever holds that company. */
#[ScopedBy([ConsolidationScope::class])]
class ConsolidationGroupCompany extends Model implements ReadByHolders
{
    protected $guarded = ['id'];

    public function whereHeld(Builder $records, array $held): void
    {
        $records->whereIn('consolidation_group_companies.company_id', $held);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
