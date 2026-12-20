<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one product costs in one company.
 *
 * Read from Odoo once per company, because `standard_price` is company-dependent and answers
 * from whichever company the read was made in. See the table's migration for what went wrong
 * when it was read for every company at once.
 */
class ProductCompanyCost extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'standard_price' => 'decimal:6',
            'synced_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
