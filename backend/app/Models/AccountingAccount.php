<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.account. account_type and internal_group drive every P&L and balance-sheet figure.
 */
class AccountingAccount extends Model
{
    use CompanyScoped, HasFactory;

    protected $table = 'accounting_accounts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reconcile' => 'boolean',
            'deprecated' => 'boolean',
            'carries_tax' => 'boolean',
            'odoo_write_date' => 'datetime',
            'odoo_create_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
