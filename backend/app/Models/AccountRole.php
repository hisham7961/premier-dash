<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one company has said one of its own accounts is for.
 *
 * Premier's own record and never sent to Odoo, like the expense and revenue categories beside it.
 */
final class AccountRole extends Model
{
    use CompanyScoped;

    protected $fillable = ['company_id', 'accounting_account_id', 'role', 'assigned_by_user_id', 'note'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'accounting_account_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id')->withTrashed();
    }
}
