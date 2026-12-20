<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.partial.reconcile. max_date lets us ask 'was this still open as of date X?'.
 */
class AccountingReconciliation extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'accounting_reconciliations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'max_date' => 'date',
            'amount' => 'decimal:6',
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
