<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mirror of account.tax.group — the line of a return a tax is reported on.
 *
 * Up to Odoo 16.0 a group names no company, because it serves all of them.
 */
class TaxGroup extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'tax_groups';

    protected $guarded = ['id'];

    public function companyColumnIsNullable(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(Tax::class, 'tax_group_id');
    }
}
