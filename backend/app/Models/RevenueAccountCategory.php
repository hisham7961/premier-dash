<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One company's classification of one of its own income accounts.
 *
 * Premier's own record, not Odoo's: written here and never sent back, because V3 §58 forbids
 * writing to Odoo. `CompanyScoped` and not `MirrorsOdoo` for the same reason as its expense
 * counterpart — there is nothing upstream to be removed from, so there is no `removed_at` to
 * honour.
 */
final class RevenueAccountCategory extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'accounting_account_id',
        'category',
        'source',
        'assigned_by_user_id',
        'note',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'accounting_account_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id')->withTrashed();
    }
}
