<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of stock.lot — batch and expiry tracking where the Odoo database enables it.
 */
class InventoryLot extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'inventory_lots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'removal_date' => 'date',
            'product_qty' => 'decimal:6',
            'odoo_write_date' => 'datetime',
            'odoo_create_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function companyColumnIsNullable(): bool
    {
        return true;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
