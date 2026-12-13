<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of res.currency.rate.
 *
 * Odoo expresses a rate as "units of this currency per one unit of the company's base
 * currency". Rates can be company-specific, so a conversion always prefers the rate
 * belonging to the company whose transaction is being converted, then falls back to the
 * company-independent rate.
 */
class CurrencyRate extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_date' => 'date',
            'rate' => 'decimal:12',
            'inverse_rate' => 'decimal:12',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
