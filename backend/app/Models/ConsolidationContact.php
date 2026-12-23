<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ReadByHolders;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which company of a group a contact in one Odoo account is, or that it is none, as somebody said it.
 *
 * It decides which dealings of the whole group are dealings inside it, so it takes the whole group to
 * be shown one.
 */
#[ScopedBy([ConsolidationScope::class])]
class ConsolidationContact extends Model implements ReadByHolders
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settled_at' => 'datetime'];
    }

    public function whereHeld(Builder $records, array $held): void
    {
        $records->whereIn('consolidation_contacts.consolidation_group_id', ConsolidationScope::whole('consolidation_group_companies', 'consolidation_group_id', $held));
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by')->withTrashed();
    }
}
