<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tax line Odoo posted on one document: the accounting record of what was charged.
 *
 * The amounts are kept as strings, as all money is here. They are already turned to the
 * document's own orientation — positive is tax charged — with `sign` carrying the
 * credit-note direction separately, so an aggregate multiplies by `sign` and never has to
 * know which side of the ledger Odoo posted the line on.
 */
class InvoiceTax extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'invoice_taxes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'base_amount_company' => 'string',
            'tax_amount_company' => 'string',
            'tax_amount' => 'string',
            'sign' => 'integer',
            'invoice_date' => 'date',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class, 'tax_group_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
