<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.bank.statement: where a statement of the bank began and where it says it ended.
 *
 * Its number and its reference are left in Odoo. They are free text, and an import often fills them
 * with the number of the bank account.
 */
class BankStatement extends Model
{
    use CompanyScoped, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'opening_balance' => 'decimal:6',
            'stated_balance' => 'decimal:6',
            'computed_balance' => 'decimal:6',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
