<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ReadByHolders;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Companies whose books may be added together, across the Odoo accounts they are kept in.
 *
 * `company_id` is the company at the head of it. Being on the list of a group says nothing yet about
 * how a company is taken in: that is what an approved structure says.
 */
#[ScopedBy([ConsolidationScope::class])]
class ConsolidationGroup extends Model implements ReadByHolders
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** Known to whoever holds one of its companies. What the others are is said to nobody but their holders. */
    public function whereHeld(Builder $records, array $held): void
    {
        $records->whereIn(
            'consolidation_groups.id',
            DB::table('consolidation_group_companies')->select('consolidation_group_id')->whereIn('company_id', $held),
        );
    }

    /** @return list<int> every company on its list, whoever is asking */
    public function companyIds(): array
    {
        return ConsolidationGroupCompany::query()
            ->withoutGlobalScope(ConsolidationScope::class)
            ->where('consolidation_group_id', $this->id)
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    public function name(string $locale): string
    {
        return $locale === 'ar' && filled($this->name_ar) ? (string) $this->name_ar : (string) $this->name;
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function companies(): HasMany
    {
        return $this->hasMany(ConsolidationGroupCompany::class);
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
