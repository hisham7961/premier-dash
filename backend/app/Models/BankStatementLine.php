<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.bank.statement.line: one movement the bank recorded, and what is left to match.
 *
 * Who paid, from which account and what they wrote stay in Odoo. Nothing here needs them, and nobody
 * has decided who may read them.
 */
class BankStatementLine extends Model
{
    use CompanyScoped, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'decimal:6',
            'amount_currency' => 'decimal:6',
            'amount_residual' => 'decimal:6',
            'is_reconciled' => 'boolean',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
